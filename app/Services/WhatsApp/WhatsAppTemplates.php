<?php

namespace App\Services\WhatsApp;

/**
 * The message templates the CRM sends. Create each one in WhatsApp Manager (category: Utility,
 * variable type: Name) with exactly these named variables, then enter its name in Settings › WhatsApp.
 */
final class WhatsAppTemplates
{
    public const string INVOICE_ISSUED = 'invoice_issued';

    public const string PAYMENT_REMINDER = 'payment_reminder';

    public const string RENEWAL_DUE = 'renewal_due';

    public const string PAYMENT_RECEIVED = 'payment_received';

    public const string RENEWAL_SUCCESS = 'renewal_success';

    /**
     * @return array<string, array{label: string, header: string|null, attaches_invoice: bool, body: string, variables: array<string, string>}>
     */
    public static function definitions(): array
    {
        return [
            self::INVOICE_ISSUED => [
                'label' => 'Invoice issued',
                'header' => 'Text: Order confirmed',
                'attaches_invoice' => false,
                'body' => "Hi {{customer_name}},\n\nThank you for your order! Your order {{order_number}} has been placed successfully.\n\nItems: {{order_items}}\nOrder total: {{order_total}}\nOrder date: {{order_date}}\n\nWe will keep you updated on the next steps. Reply to this message if you need any help.\n\nRegards,\n{{business_name}} team",
                'variables' => [
                    'customer_name' => 'Contact name',
                    'order_number' => 'Invoice number',
                    'order_items' => 'Invoice items',
                    'order_total' => 'Invoice total',
                    'order_date' => 'Issue date',
                    'business_name' => 'Your business name',
                ],
            ],
            self::PAYMENT_REMINDER => [
                'label' => 'Payment reminder',
                'header' => 'Document (the invoice PDF)',
                'attaches_invoice' => true,
                'body' => "Hi {{customer_name}},\n\nThis is a reminder that invoice {{invoice_number}} for {{balance_due}} was due on {{due_date}}.\n\nPlease ignore this message if you have already paid.\n\nRegards,\n{{business_name}} team",
                'variables' => [
                    'customer_name' => 'Contact name',
                    'invoice_number' => 'Invoice number',
                    'balance_due' => 'Balance due',
                    'due_date' => 'Due date',
                    'business_name' => 'Your business name',
                ],
            ],
            self::RENEWAL_DUE => [
                'label' => 'Renewal coming up',
                'header' => null,
                'attaches_invoice' => false,
                'body' => "Hi {{customer_name}},\n\nYour {{product_name}} subscription is due for renewal on *{{renewal_date}}*.\n\nRenewal amount:* {{amount}} *\n\nPlease renew before the due date to avoid any interruption in service. Reply to this message if you have any questions.\n\nRegards,\n{{business_name}} team",
                'variables' => [
                    'customer_name' => 'Contact name',
                    'product_name' => 'Product',
                    'renewal_date' => 'Renewal date',
                    'amount' => 'Amount',
                    'business_name' => 'Your business name',
                ],
            ],
            self::PAYMENT_RECEIVED => [
                'label' => 'Payment received',
                'header' => 'Text: Payment received',
                'attaches_invoice' => false,
                'body' => "Hi {{customer_name}},\n\nWe have received your payment of {{amount}} towards invoice {{invoice_number}}.\n\nPayment date: {{payment_date}}\nPayment mode: {{payment_mode}}\nReference: {{payment_reference}}\n\nThank you for your prompt payment.\n\nRegards,\n{{business_name}} team",
                'variables' => [
                    'customer_name' => 'Contact name',
                    'amount' => 'Amount received',
                    'invoice_number' => 'Invoice number',
                    'payment_date' => 'Payment date',
                    'payment_mode' => 'Payment mode',
                    'payment_reference' => 'Payment reference',
                    'business_name' => 'Your business name',
                ],
            ],
            self::RENEWAL_SUCCESS => [
                'label' => 'Renewal confirmed',
                'header' => null,
                'attaches_invoice' => false,
                'body' => "Hi {{customer_name}},\n\nYour {{product_name}} subscription has been renewed successfully.\n\nValid till: {{valid_till}}\nInvoice: {{invoice_number}}\n\nThank you for continuing with us. We look forward to serving you for another term.\n\nRegards,\n{{business_name}} team",
                'variables' => [
                    'customer_name' => 'Contact name',
                    'product_name' => 'Product',
                    'valid_till' => 'New renewal date',
                    'invoice_number' => 'Invoice number ("-" for a manual renewal)',
                    'business_name' => 'Your business name',
                ],
            ],
        ];
    }

    /**
     * Fill a template body with its values, for the message log.
     *
     * @param  array<string, string>  $values
     */
    public static function preview(string $type, array $values): string
    {
        $body = self::definitions()[$type]['body'];

        foreach ($values as $name => $value) {
            $body = str_replace('{{'.$name.'}}', $value, $body);
        }

        return $body;
    }
}
