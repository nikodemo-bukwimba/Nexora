<?php

namespace Modules\PharmaMarketing\Sms;

use Modules\PharmaMarketing\Models\Customer;
use Modules\PharmaMarketing\Models\ProductUpdate;

interface SmsTemplateInterface
{
    /**
     * Render the full SMS body string.
     *
     * @param  ProductUpdate  $update        The product update / promotion record
     * @param  Customer       $customer      The recipient customer
     * @param  array          $productNames  Already-resolved product name strings
     * @return string
     */
    public function render(ProductUpdate $update, Customer $customer, array $productNames): string;
}