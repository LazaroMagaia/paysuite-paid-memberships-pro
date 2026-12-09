# PaySuite Payment Gateway for Paid Memberships Pro

Accept payments for your [Paid Memberships Pro](https://www.paidmembershipspro.com/) site through [PaySuite](https://paysuite.tech): M-Pesa, e-Mola, Mkesh and Credit/Debit Card, all in Mozambican Metical (MZN).

## Features

- Adds **PaySuite** as a payment gateway in Paid Memberships Pro.
- Adds the **Mozambican Metical (MZN)** currency to PMPro.
- Redirects customers to the PaySuite hosted checkout and activates the membership automatically after payment.
- Secure webhook handling with **HMAC-SHA256 signature verification**.
- Verifies the paid amount and payment ID against the PMPro order before activating a membership.
- Idempotent order completion: repeated webhooks never activate a membership twice.
- Falls back to checking the payment status when the customer returns to your site, in case the webhook is delayed.
- Creates (or reuses) a **PaySuite contact** for each member and links it to the payment.
- Supports PMPro discount codes and sends the standard PMPro checkout emails.

## Requirements

- WordPress 5.0 or higher
- PHP 7.4 or higher
- [Paid Memberships Pro](https://wordpress.org/plugins/paid-memberships-pro/) (active)
- A PaySuite **company account** with API access (personal accounts do not include API access)
- Store currency set to **MZN**

## Installation

1. Upload the plugin folder to `/wp-content/plugins/`, or install the ZIP via **Plugins > Add New > Upload Plugin**.
2. Activate the plugin through the **Plugins** menu.
3. Make sure Paid Memberships Pro is installed and active.

## Configuration

1. In your PaySuite dashboard, go to **Settings > API Access** and copy your **API token**.
2. In WordPress, go to **Memberships > Settings > Payment Gateway & SSL**.
3. Set **Currency** to **Mozambican Metical (MT)** and **Payment Gateway** to **PaySuite for Paid Memberships Pro**.
4. Fill in the PaySuite fields:

   | Field | Description |
   | --- | --- |
   | Customer Message | Text shown to the customer at checkout. |
   | Token | Your PaySuite API token. |
   | Webhook Secret | The webhook secret from your PaySuite merchant settings. |

5. Copy the **Webhook URL** shown on that page and add it as the webhook URL in your PaySuite merchant settings:

   ```
   https://your-site.com/wp-json/paysuite-payment-gateway/v1/process-action
   ```

6. Save the settings.

> Your site must be reachable over the public internet (HTTPS recommended) for PaySuite to deliver webhooks. For local development, use a tunnel such as ngrok.

## How it works

1. The customer chooses a membership level and submits the PMPro checkout form.
2. The plugin creates a pending PMPro order and a PaySuite payment request, then redirects the customer to the PaySuite checkout page.
3. After paying, PaySuite sends a `payment.success` or `payment.failed` webhook to your site.
4. The plugin validates the signature, order reference, payment ID and amount, then activates the membership and sends the PMPro confirmation emails.
5. The customer is sent back to your site. If the webhook has not arrived yet, the plugin checks the payment status directly with PaySuite.

### PaySuite contacts

On the first checkout, the plugin looks for a PaySuite contact with the member's email. If none exists, it creates one. The contact ID is stored in the user meta key `_paysuite_contact_id` and sent as `contact_id` with every payment. If the contact cannot be created, the payment still goes through without it.

## Limitations

- **No recurring payments.** PaySuite does not support recurring billing, so memberships are activated as one-time payments. Levels with an expiration date are supported.
- **MZN only.** Checkout is blocked if the PMPro currency is not MZN.
- Billing address and card fields are disabled at checkout, since payment details are collected on the PaySuite page.

## Troubleshooting

Enable WordPress debug logging in `wp-config.php`:

```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
```

Plugin messages are written to `wp-content/debug.log`, prefixed with `[paysuite]`.

| Problem | Likely cause |
| --- | --- |
| "Currency not supported!" at checkout | PMPro currency is not set to MZN. |
| "Token not configured." | The API token is empty in the gateway settings. |
| Webhook returns 401 / "invalid signature" | The Webhook Secret does not match the one in PaySuite. |
| Membership not activated after payment | Webhook URL not set in PaySuite, or the site is not publicly reachable. |
| "Amount mismatch" in the log | The paid amount differs from the PMPro order total. |

## Support

For plugin or payment questions, contact PaySuite at [suporte@paysuite.co.mz](mailto:suporte@paysuite.co.mz). API documentation is available at [paysuite.tech/docs](https://paysuite.tech/docs).

## License

Licensed under the [GNU General Public License v3.0](https://www.gnu.org/licenses/gpl-3.0.html).

Copyright 2023-2026 PaySuite.