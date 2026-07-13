<?php

namespace Modules\PharmaMarketing\Sms\Templates;

use Modules\PharmaMarketing\Models\Customer;
use Modules\PharmaMarketing\Models\ProductUpdate;
use Modules\PharmaMarketing\Sms\SmsTemplateEngine;
use Modules\PharmaMarketing\Sms\SmsTemplateInterface;

/**
 * Template 2 — Product Advertisement (no discount)
 *
 * User provides:
 *   - promotion_text  (e.g. "dawa ya kutibu maji ya kunywa")
 *   - contact_phone   (e.g. 0768931029)
 *
 * Auto-filled:
 *   - selected product names  (from product_ids)
 *   - app_link                (from update or config fallback)
 *
 * Output example:
 *   Mpendwa mteja, Karibu Bariki Pharmacy ujipatie dawa ya kutibu maji ya kunywa Germisep 0.5g.
 *
 *   Tupigie sasa kutoa oda yako 0768931029 au pakua application yetu kwa
 *   kubonyeza link hapo chini itakayokuwezesha kuwasilisha oda yako kwetu kidigitali.
 *
 *   Your Health Comes First
 *
 *   https://customer-app-link
 */
class AdvertisementTemplate implements SmsTemplateInterface
{
    public function render(ProductUpdate $update, Customer $customer, array $productNames): string
    {
        $advertisementText = trim($update->promotion_text ?? '');
        $contactPhone      = trim($update->contact_phone ?? config('pharma_marketing.sms.contact_phone', ''));
        $appLink           = trim($update->app_link ?? config('pharma_marketing.sms.app_link', ''));
        $productList       = SmsTemplateEngine::formatProductList($productNames);

        $context = trim("{$advertisementText} {$productList}");

        return "Mpendwa mteja, Karibu Bariki Pharmacy ujipatie {$context}.\n\n"
             . "Tupigie sasa kutoa oda yako {$contactPhone} au pakua application yetu kwa kubonyeza link hapo chini itakayokuwezesha kuwasilisha oda yako kwetu kidigitali.\n\n"
             . "Your Health Comes First\n\n"
             . "{$appLink}";
    }
}