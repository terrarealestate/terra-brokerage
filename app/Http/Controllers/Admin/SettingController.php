<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Setting;
use App\Services\ExchangeRate;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public const FIELDS = [
        'General' => [
            'site_name' => ['Platform name', 'text', 'Terra Brokerage'],
            'site_tagline' => ['Tagline (footer)', 'textarea', 'Trusted real-estate brokerage connecting buyers, sellers, agents and independent partners across Rwanda.'],
            'company_email' => ['Contact email', 'email', 'info@terra.rw'],
            'company_phone' => ['Contact phone', 'text', '+250 788 000 000'],
            'company_address' => ['Office address', 'text', 'KG 7 Ave, Kigali, Rwanda'],
            'currency' => ['Currency code', 'text', 'RWF'],
            'usd_rate_mode' => ['US dollar rate', 'select', 'live', ['live' => 'Live rate, updated every day', 'fixed' => 'Fixed rate, typed here']],
            'usd_rate' => ['RWF for 1 US dollar', 'number', '1470'],
        ],
        'Commissions' => [
            'default_commission' => ['Default listing commission (%)', 'number', '5'],
            'default_agent_share' => ['Default in-house agent share of commission (%)', 'number', '40'],
            'partner_platform_fee' => ['Fallback partner platform fee (%)', 'number', '20'],
            'referral_commission' => ['Partner referral commission (% of deal commission)', 'number', '10'],
        ],
        'Buyer tools' => [
            'mortgage_rate' => ['Default mortgage interest rate shown in the calculator (%)', 'number', '16'],
        ],
        'Payments' => [
            'payment_instructions' => ['Subscription payment instructions', 'textarea', 'MoMo Pay 123456 · Bank of Kigali 0001-2345678-90 (Terra Brokerage Ltd)'],
        ],
    ];

    public function index()
    {
        return view('admin.settings', ['groups' => self::FIELDS]);
    }

    public function update(Request $request)
    {
        $rules = [];
        foreach (self::FIELDS as $fields) {
            foreach ($fields as $key => [$label, $type]) {
                $rules[$key] = $type === 'number' ? ['sometimes', 'required', 'numeric', 'between:0,100'] : ['nullable', 'string', 'max:500'];
            }
        }
        $rules['usd_rate'] = ['sometimes', 'required', 'numeric', 'between:100,100000']; // not a percentage
        $rules['usd_rate_mode'] = ['sometimes', 'required', 'in:live,fixed'];
        $data = $request->validate($rules);

        $wasLive = ExchangeRate::isLive();
        $live = ($data['usd_rate_mode'] ?? ($wasLive ? 'live' : 'fixed')) === 'live';
        if ($live) {
            unset($data['usd_rate']); // an old open page must not overwrite today's rate
        }
        foreach ($data as $key => $value) {
            Setting::put($key, $value);
        }

        if (! $live) {
            Setting::put('usd_rate_updated_at', null);
            Property::refreshUsdPrices();
        } elseif (! $wasLive && ! ExchangeRate::refresh()) {
            return back()->with('success', 'Settings saved. The live dollar rate could not be loaded right now, so the last rate stays in use. It will be tried again automatically.');
        }

        return back()->with('success', 'Settings saved.');
    }
}
