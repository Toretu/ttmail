<?php
declare(strict_types=1);

namespace Mailings;

use Mailings\Auth\Auth;
use Mailings\Http\AuthController;
use Mailings\Http\CampaignController;
use Mailings\Http\ContactActions;
use Mailings\Http\CrudController;
use Mailings\Http\HttpException;
use Mailings\Http\ImportController;
use Mailings\Http\Json;
use Mailings\Http\RecordActions;
use Mailings\Http\GroupController;
use Mailings\Http\RecipientController;
use Mailings\Http\MessageController;
use Mailings\Http\SendController;
use Mailings\Http\SettingsController;
use Mailings\Http\ReplyController;
use Mailings\Http\ReplyInboxController;
use Mailings\Http\ResponseController;
use Mailings\Http\UnsubscribeController;
use Mailings\Http\UserController;
use Mailings\Http\Router;

final class App
{
    public static function run(): never
    {
        try {
            $path = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';
            if ($path === '/' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
                header('Location: /dashboard.html', true, 302);
                exit;
            }
            Auth::enforce($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
            $result = self::router()->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
            $status = 200;
            if (is_array($result) && isset($result['_status'])) {
                $status = $result['_status'];
                unset($result['_status']);
            }
            Json::send($status, $result);
        } catch (HttpException $e) {
            Json::send($e->status, ['error' => $e->getMessage(), 'details' => $e->errors]);
        } catch (\Throwable $e) {
            error_log((string) $e);
            Json::send(500, ['error' => 'Internal server error']);
        }
    }

    private static function router(): Router
    {
        $companies = new CrudController(
            'companies',
            Schema::companyRules(),
            ['name', 'city', 'org_number'],
            ['status', 'category', 'city'],
            'Company'
        );
        $contacts = new CrudController(
            'contacts',
            Schema::contactRules(),
            ['first_name', 'last_name', 'email'],
            ['company_id', 'consent_status'],
            'Contact'
        );

        $campaigns = new CrudController(
            'campaigns',
            Schema::campaignRules(),
            ['name', 'description'],
            ['status'],
            'Campaign'
        );
        $campaignActions = new CampaignController($campaigns);
        $groupsCrud = new CrudController('contact_groups', Schema::groupRules(), ['name'], ['is_active'], 'Group');
        $groups = new GroupController($groupsCrud);
        $recipients = new RecipientController($campaigns);
        $message = new MessageController($campaigns);
        $send = new SendController($campaigns);
        $unsubscribe = new UnsubscribeController();
        $reply = new ReplyController();
        $inbox = new ReplyInboxController();
        $responses = new ResponseController();

        $recordActions = new RecordActions($companies, $contacts);
        $mailboxes = new CrudController('mailboxes', Schema::mailboxRules(), ['display_name', 'email'], ['is_active'], 'Mailbox');
        $settings = new SettingsController();
        $auth = new AuthController();
        $users = new CrudController('users', Schema::userRules(), ['email', 'display_name'], ['role', 'is_active'], 'User');
        $userActions = new UserController($users);

        $router = new Router();
        $router->add('GET', '/api/health', static function (): array {
            Database::connect()->query('SELECT 1');
            return ['status' => 'ok', 'environment' => Config::get('APP_ENV', 'production')];
        });
        $router->add('GET', '/api/companies', [$companies, 'list']);
        $router->add('POST', '/api/companies', [$companies, 'create']);
        $router->add('POST', '/api/companies/import', [new ImportController(), 'companies']);
        $router->add('GET', '/api/companies/{id}', [$companies, 'get']);
        $router->add('PUT', '/api/companies/{id}', [$companies, 'update']);
        $router->add('DELETE', '/api/companies/{id}', [$recordActions, 'deleteCompany']);
        $router->add('GET', '/api/contacts', [$contacts, 'list']);
        $router->add('POST', '/api/contacts', [$contacts, 'create']);
        $router->add('POST', '/api/contacts/import', [new ImportController(), 'contacts']);
        $router->add('GET', '/api/contacts/{id}', [$contacts, 'get']);
        $router->add('PUT', '/api/contacts/{id}', [$contacts, 'update']);
        $router->add('DELETE', '/api/contacts/{id}', [$recordActions, 'deleteContact']);
        $router->add('POST', '/api/contacts/{id}/unsubscribe', [new ContactActions($contacts), 'unsubscribe']);
        $router->add('GET', '/api/auth/config', [$auth, 'config']);
        $router->add('GET', '/api/me', [$auth, 'me']);
        $router->add('GET', '/auth/login', [$auth, 'login']);
        $router->add('GET', '/auth/callback', [$auth, 'callback']);
        $router->add('POST', '/auth/dev-login', [$auth, 'devLogin']);
        $router->add('POST', '/auth/logout', [$auth, 'logout']);
        $router->add('GET', '/api/users', [$users, 'list']);
        $router->add('POST', '/api/users', [$users, 'create']);
        $router->add('PUT', '/api/users/{id}', [$userActions, 'update']);
        $router->add('GET', '/api/settings/graph', [$settings, 'graph']);
        $router->add('POST', '/api/settings/graph/test', [$settings, 'testGraph']);
        $router->add('GET', '/api/mailboxes', [$mailboxes, 'list']);
        $router->add('POST', '/api/mailboxes', [$mailboxes, 'create']);
        $router->add('PUT', '/api/mailboxes/{id}', [$mailboxes, 'update']);
        $router->add('GET', '/api/campaigns', [$campaigns, 'list']);
        $router->add('GET', '/api/campaign-overview', [$campaignActions, 'overview']);
        $router->add('POST', '/api/campaigns', [$campaigns, 'create']);
        $router->add('GET', '/api/campaigns/{id}', [$campaigns, 'get']);
        $router->add('PUT', '/api/campaigns/{id}', [$campaigns, 'update']);
        $router->add('DELETE', '/api/campaigns/{id}', [$campaignActions, 'deleteCampaign']);
        $router->add('GET', '/api/campaigns/{id}/products', [$campaignActions, 'products']);
        $router->add('POST', '/api/campaigns/{id}/products', [$campaignActions, 'createProduct']);
        $router->add('PUT', '/api/products/{id}', [$campaignActions, 'updateProduct']);
        $router->add('GET', '/api/campaigns/{id}/sales', [$campaignActions, 'sales']);
        $router->add('POST', '/api/campaigns/{id}/sales', [$campaignActions, 'createSale']);
        $router->add('PUT', '/api/sales/{id}', [$campaignActions, 'updateSale']);
        $router->add('GET', '/api/campaigns/{id}/message', [$message, 'get']);
        $router->add('PUT', '/api/campaigns/{id}/message', [$message, 'save']);
        $router->add('POST', '/api/campaigns/{id}/message/preview', [$message, 'preview']);
        $router->add('POST', '/api/campaigns/{id}/message/test', [$message, 'test']);
        $router->add('GET', '/api/campaigns/{id}/send', [$send, 'status']);
        $router->add('POST', '/api/campaigns/{id}/send/approve', [$send, 'approve']);
        $router->add('POST', '/api/campaigns/{id}/send/pause', [$send, 'pause']);
        $router->add('POST', '/api/campaigns/{id}/send/resume', [$send, 'resume']);
        $router->add('POST', '/api/campaigns/{id}/send/retry-failed', [$send, 'retryFailed']);
        $router->add('GET', '/unsubscribe', [$unsubscribe, 'show']);
        $router->add('POST', '/unsubscribe', [$unsubscribe, 'confirm']);
        $router->add('GET', '/reply', [$reply, 'show']);
        $router->add('POST', '/reply', [$reply, 'submit']);
        $router->add('GET', '/api/campaigns/{id}/responses', [$responses, 'list']);
        $router->add('POST', '/api/campaigns/{id}/responses/{response_id}/apply', [$responses, 'apply']);
        $router->add('POST', '/api/campaigns/{id}/responses/{response_id}/dismiss', [$responses, 'dismiss']);
        $router->add('GET', '/api/replies', [$inbox, 'list']);
        $router->add('POST', '/api/replies/sync', [$inbox, 'sync']);
        $router->add('GET', '/api/replies/{id}', [$inbox, 'get']);
        $router->add('PUT', '/api/replies/{id}', [$inbox, 'update']);
        $router->add('GET', '/api/groups', [$groups, 'list']);
        $router->add('POST', '/api/groups', [$groupsCrud, 'create']);
        $router->add('GET', '/api/groups/{id}', [$groupsCrud, 'get']);
        $router->add('PUT', '/api/groups/{id}', [$groupsCrud, 'update']);
        $router->add('DELETE', '/api/groups/{id}', [$groups, 'delete']);
        $router->add('GET', '/api/groups/{id}/members', [$groups, 'members']);
        $router->add('POST', '/api/groups/{id}/members', [$groups, 'addMembers']);
        $router->add('DELETE', '/api/groups/{id}/members/{contact_id}', [$groups, 'removeMember']);
        $router->add('GET', '/api/campaigns/{id}/recipients', [$recipients, 'list']);
        $router->add('POST', '/api/campaigns/{id}/recipients', [$recipients, 'add']);
        $router->add('DELETE', '/api/campaigns/{id}/recipients/{contact_id}', [$recipients, 'remove']);
        $router->add('GET', '/api/campaigns/{id}/summary', [$campaignActions, 'summary']);
        return $router;
    }
}
