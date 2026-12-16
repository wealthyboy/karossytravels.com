<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePricingSettingRequest;
use App\Models\PricingSetting;
use App\Support\AuditLogger;

final class PricingController extends Controller
{
    public function index()
    {
        return PricingSetting::whereIn('product_type', ['airline', 'hotel'])->get();
    }

    public function update(UpdatePricingSettingRequest $request, string $product, AuditLogger $audit)
    {
        $setting = PricingSetting::firstOrCreate(['product_type' => $product], ['markup_type' => 'percentage', 'adjustment_type' => 'markup', 'currency' => 'USD', 'enabled' => false]);
        $before = $setting->toArray();
        $data = $request->validated();
        $setting->update([...$data, 'markup_type' => 'percentage', 'enabled' => $request->boolean('enabled'), 'markup_value' => filled($data['markup_value'] ?? null) ? $data['markup_value'] : null]);
        $audit->record('pricing.updated', ucfirst($product).' pricing updated from CRM.', $setting, $before, $setting->fresh()->toArray());

        return $setting->fresh();
    }
}
