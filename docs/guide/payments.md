# Managing Payments

Track payments received against invoices and process online payments.

## Recording a Payment

1. Go to **Payments** in the navigation
2. Click **New Payment** (or use the button on an invoice page)
3. Select the **Customer** and the **Invoice**
4. Enter the **Amount** received
5. Choose the **Payment Type** (cash, check, credit card, online gateway, etc.)
6. Add any **Notes** or reference numbers
7. Click **Save**

## Payment Types

Configure payment types under **Settings → Payment Types**:

| Type | Use Case |
|------|----------|
| **Cash** | Manual cash payments |
| **Check** | Physical check deposits |
| **Credit Card** | Card payments processed externally |
| **Online Payment** | Gateway-processed payments (PayPal, Stripe, etc.) |

## Online Payment Gateways

Simple Invoices integrates with several payment gateways:

- **PayPal** — Standard PayPal checkout
- **Stripe** — Credit/debit card processing
- **Authorize.net** — US-based payment gateway
- **Adyen** — International payment platform
- **Coinbase Commerce** — Cryptocurrency payments
- **eWay** — Australian/NZ payment gateway
- **Ko-fi** — Simple donation/payment platform
- **PaymentsGateway** — Generic gateway connector

### Setting Up a Gateway

1. Open **People → Billers** and edit the biller that gets paid
2. Enter the API credentials from your gateway provider, including the signing key where there is one
3. Save changes
4. Choose the gateway under online payment in the invoice preference you use
5. Set up payment notices, as below
6. Make one small test payment and check that the invoice shows it

> **Note:** Payment gateway secrets are encrypted when `SI_GATEWAY_SECRETS_KEY` is set.

### Payment Notices

A payment notice (webhook) is how a gateway tells Simple Invoices that an invoice was paid. Your site must be reachable from the internet over HTTPS. Add the address below in the gateway's dashboard, after `https://your-site/index.php?module=api&view=`. The biller's edit page shows the full address with the numbers filled in.

| Gateway | Address ending | Also needed on the biller |
|---|---|---|
| Stripe | `stripe_webhook&biller_id=ID&domain_id=ID` | Webhook secret. Send the `checkout.session.completed` event. |
| Authorize.net | `authorizenet_webhook&biller_id=ID&domain_id=ID` | Signature key. Send the `net.authorize.payment.authcapture.created` and `net.authorize.payment.capture.created` events. |
| Adyen | `adyen_webhook` | HMAC key. Add a standard webhook that sends the `AUTHORISATION` event. |
| PayPal | `paypal_webhook&biller_id=ID&domain_id=ID` | Nothing extra. Send the `PAYMENT.CAPTURE.COMPLETED` event. |
| Mollie | Set up automatically | Nothing extra |

Notices that cannot be proved genuine are refused and noted in `tmp/log/si.log`. PaymentsGateway (ACH) and Ko-fi payments are never recorded automatically: check them with the provider and add them by hand. Coinbase closed Coinbase Commerce in 2026, so it can no longer take new payments.

## Payment Reports

View payment history under **Reports**:
- Total payments by period
- Payments by customer
- Outstanding (unpaid) invoices
- Debtor aging analysis

## Refunds & Credits

To issue a credit or refund:

1. Open the payment record
2. Use the **Refund** option if available
3. Record the refund as a negative payment against the same invoice
