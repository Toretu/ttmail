# Campaign products and sales

Each campaign has its own products (e.g. Full page, Half page, Middle page, Last page, Back cover) with a price and a number available. Leave the number empty for unlimited.

UI: `http://127.0.0.1:8081/campaigns.html` (create a campaign, add products, register sales, see the summary).

## Home overview

The home page (`/dashboard.html`) lists current (active and draft) and previous (closed) campaigns. Each campaign name opens its campaign editor. Totals cover all campaigns, including closed ones:

- **Sent:** campaign recipients with a successful `sent` status; test mails and unknown outcomes are not counted.
- **Email replies:** stored messages matched to the campaign. Matching is approximate; see [replies.md](replies.md).
- **Form responses:** the latest submitted answer per contact and campaign, including handled answers.
- **Sold value:** quantity × recorded unit price for sold sales only, in NOK. Reserved and cancelled sales are excluded. Items sold counts their quantities.

The overview reads the database; it does not send mail, change campaigns, or fetch replies from Microsoft. Email replies appear after the normal reply-fetch job runs.

## API

| Method | Path | Purpose |
|---|---|---|
| GET/POST | `/api/campaigns` | List / create (`name`, `description`, `status`) |
| GET | `/api/campaign-overview` | All campaigns with sent, email reply, form response, sold quantity and sold value totals (viewer or higher) |
| GET/PUT | `/api/campaigns/{id}` | Read / update |
| GET/POST | `/api/campaigns/{id}/products` | List / add (`name`, `price`, `quantity_available`, `description`, `sort_order`). Adding needs the **admin** role (ADR-010). |
| PUT | `/api/products/{id}` | Change price, name or capacity (**admin**) |
| GET/POST | `/api/campaigns/{id}/sales` | List (filter `status`, `product_id`, `company_id`) / register (`product_id`, `company_id`, `quantity`, `status`, `unit_price`, `notes`) (editor) |
| PUT | `/api/sales/{id}` | Change `status`, `quantity`, `unit_price`, `notes` (editor) |
| GET | `/api/campaigns/{id}/summary` | Per product: capacity, reserved, sold, remaining, values; plus totals |

## Rules
- Prices are non-negative with at most 2 decimals (`1500,50` is accepted).
- `quantity_available` empty/null = unlimited. It cannot be set below what is already reserved or sold (409).
- Reserved and sold count against the capacity; cancelled does not. Exceeding it returns 409 ("Only N left" / "sold out").
- A sale stores the price at the time (`unit_price`, defaults to the product price), so later price changes do not change history.
- The product must belong to the campaign in the URL.

## Deleting a campaign
`DELETE /api/campaigns/{id}` with body `{"confirm_name": "<exact campaign name>"}`. A missing or non-matching name returns 422 and nothing is deleted. On success the campaign, its products and all its sales are removed in one transaction (companies are untouched) and the counts are returned. This cannot be undone. In the UI the Delete button on the campaigns page stays disabled until the name is typed exactly.
