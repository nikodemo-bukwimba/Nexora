<?php

namespace Modules\PharmaMarketing\Sms\Templates;

use Modules\PharmaMarketing\Models\Customer;
use Modules\PharmaMarketing\Models\ProductUpdate;
use Modules\PharmaMarketing\Sms\SmsTemplateEngine;
use Modules\PharmaMarketing\Sms\SmsTemplateInterface;

/**
 * Template 1 — Promotion (with discount)
 *
 * User provides:
 *   - discount_percentage  (e.g. 5)
 *   - promotion_text       (e.g. "ukinunua dawa ya kutibu maji ya kunywa")
 *   - contact_phone        (e.g. 0768931029)
 *
 * Auto-filled:
 *   - selected product names  (from product_ids)
 *   - app_link                (from update or config fallback)
 *
 * Output example:
 *   Mpendwa mteja, Bariki Pharmacy tunapenda kukujulisha kwamba tuna ofa ya
 *   Punguzo la bei kwa 5% ukinunua dawa ya kutibu maji ya kunywa Germisep 0.5g.
 *
 *   Tupigie sasa unufaike na ofa hii 0768931029 au pakua application yetu kwa
 *   kubonyeza link hapo chini itakayokuwezesha kuwasilisha oda yako kwetu kidigitali.
 *
 *   Your Health Comes First
 *
 *   https://customer-app-link
 */
class PromotionTemplate implements SmsTemplateInterface
{
    public function render(ProductUpdate $update, Customer $customer, array $productNames): string
    {
        $discount       = (float) ($update->discount_percentage ?? 0);
        $promotionText  = trim($update->promotion_text ?? '');
        $contactPhone   = trim($update->contact_phone ?? config('pharma_marketing.sms.contact_phone', ''));
        $appLink        = trim($update->app_link ?? config('pharma_marketing.sms.app_link', ''));
        $productList    = SmsTemplateEngine::formatProductList($productNames);

        // "Punguzo la bei kwa" is constant — never editable
        $discountPhrase = "Punguzo la bei kwa {$discount}%";

        // Build the context sentence: "...kwa 5% ukinunua ... Germisep 0.5g"
        $context = trim("{$discountPhrase} {$promotionText} {$productList}");

        return "Mpendwa mteja, Bariki Pharmacy tunapenda kukujulisha kwamba tuna ofa ya {$context}.\n\n"
             . "Tupigie sasa unufaike na ofa hii {$contactPhone} au pakua application yetu kwa kubonyeza link hapo chini itakayokuwezesha kuwasilisha oda yako kwetu kidigitali.\n\n"
             . "Your Health Comes First\n\n"
             . "{$appLink}";
    }
}