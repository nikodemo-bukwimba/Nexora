<?php

namespace Modules\PharmaMarketing\Sms;

use Modules\PharmaMarketing\Models\Customer;
use Modules\PharmaMarketing\Models\ProductUpdate;

/**
 * SmsTemplateEngine
 *
 * Entry point for rendering SMS messages. Resolves the correct template
 * class from the update's sms_template_type and delegates rendering to it.
 *
 * Adding a new template:
 *   1. Create a class that implements SmsTemplateInterface in this namespace.
 *   2. Register it in the $templates map below.
 *   3. No other files need to change.
 */
class SmsTemplateEngine
{
    /**
     * Map of sms_template_type value → template class.
     * Add new templates here.
     */
    private static array $templates = [
        'promotion'     => Templates\PromotionTemplate::class,
        'advertisement' => Templates\AdvertisementTemplate::class,
    ];

    /**
     * Render the SMS body for the given update and customer.
     *
     * @throws \RuntimeException  if sms_template_type is not registered
     */
    public static function render(ProductUpdate $update, Customer $customer, array $productNames): string
    {
        $type  = $update->sms_template_type ?? 'advertisement';
        $class = self::$templates[$type] ?? null;

        if (!$class) {
            throw new \RuntimeException(
                "Unknown SMS template type: '{$type}'. " .
                "Registered types: " . implode(', ', array_keys(self::$templates))
            );
        }

        return (new $class())->render($update, $customer, $productNames);
    }

    /**
     * Format an array of product names into a natural readable string.
     *
     *   []                          → ''
     *   ['Panadol']                 → 'Panadol'
     *   ['Panadol', 'ORS']          → 'Panadol na ORS'
     *   ['Panadol', 'ORS', 'Vit C'] → 'Panadol, ORS na Vit C'
     */
    public static function formatProductList(array $names): string
    {
        $names = array_values(array_filter($names));

        return match (count($names)) {
            0       => '',
            1       => $names[0],
            2       => "{$names[0]} na {$names[1]}",
            default => implode(', ', array_slice($names, 0, -1)) . ' na ' . end($names),
        };
    }
}