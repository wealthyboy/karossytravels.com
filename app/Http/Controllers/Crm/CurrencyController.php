<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateCurrencySettingRequest;
use App\Models\CurrencySetting;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class CurrencyController extends Controller
{
    public function index()
    {
        return CurrencySetting::orderBy('code')->get();
    }

    public function update(UpdateCurrencySettingRequest $request, AuditLogger $audit)
    {
        DB::transaction(function () use ($request, $audit) {
            foreach ($request->validated('currencies') as $code => $values) {
                $currency = ctype_digit((string) $code) ? CurrencySetting::findOrFail((int) $code) : CurrencySetting::firstOrNew(['code' => strtoupper($code)]);
                $before = $currency->toArray();
                $currency->name ??= strtoupper($code);
                $currency->symbol ??= strtoupper($code);
                $values['enabled'] = (bool) ($values['enabled'] ?? false);
                $values['manual_rate'] = filled($values['manual_rate'] ?? null) ? $values['manual_rate'] : null;
                $values['adjustment_percent'] = $values['adjustment_type'] === 'none' ? null : ($values['adjustment_percent'] ?? 0);
                $currency->fill($values)->save();
                $audit->record('currency.updated', $currency->code.' exchange settings updated from CRM.', $currency, $before, $currency->fresh()->toArray());
            }
        });
        Cache::forget('travel:exchange-rates:USD');

        return CurrencySetting::orderBy('code')->get();
    }
}
