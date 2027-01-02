<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A listing can be priced in USD or RWF. The RWF value is always kept for search, offers and reports. */
class UsdPriceTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::where('email', 'admin@terra.rw')->firstOrFail();
    }

    private function save(array $data, ?Property $property = null): Property
    {
        $data += [
            'title' => 'Dollar apartment', 'description' => 'A bright apartment close to everything.', 'type' => 'apartment', 'purpose' => 'rent',
            'district' => 'Gasabo', 'status' => 'approved', 'commission_rate' => 5, 'owner' => ['full_name' => 'Owner', 'phone' => '0780000123'],
        ];
        $this->actingAs($this->admin());
        ($property ? $this->put(route('admin.properties.update', $property), $data) : $this->post(route('admin.properties.store'), $data))->assertSessionHasNoErrors();
        $saved = $property?->fresh() ?? Property::latest('id')->firstOrFail();

        return $saved;
    }

    public function test_a_price_in_dollars_is_shown_in_dollars(): void
    {
        $p = $this->save(['price' => 3000, 'currency' => 'USD']);

        $this->assertSame(['3000.00', '4410000.00'], [$p->price_usd, $p->price]);
        foreach ([route('properties.show', $p), route('properties.index', ['q' => 'Dollar apartment']), route('properties.index', ['q' => 'Dollar apartment', 'view' => 'map'])] as $url) {
            $this->get($url)->assertOk()->assertSee('USD 3,000')->assertDontSee('RWF 3,000');
        }
        $this->get(route('properties.show', $p))->assertSee('about RWF 4,410,000');
        $this->get(route('admin.properties.edit', $p))->assertOk()->assertSee('value="3000"', false);
    }

    public function test_a_price_in_francs_works_as_before_and_can_be_switched(): void
    {
        $p = $this->save(['price' => 800000]); // a form without the currency choice means RWF
        $this->assertSame([null, '800000.00', 'RWF 800,000 /month'], [$p->price_usd, $p->price, $p->price_label]);

        $p = $this->save(['price' => 850, 'currency' => 'USD'], $p);
        $this->assertSame('USD 850 /month', $p->price_label);
        $p = $this->save(['price' => 900000, 'currency' => 'RWF'], $p);
        $this->assertSame([null, 'RWF 900,000 /month'], [$p->price_usd, $p->price_label]);

        $this->post(route('admin.properties.store'), ['status' => 'approved', 'commission_rate' => 5, 'price' => 5, 'currency' => 'EUR'])->assertSessionHasErrors('currency');
    }

    public function test_search_and_sorting_compare_in_francs(): void
    {
        $dollars = $this->save(['price' => 3000, 'currency' => 'USD', 'title' => 'Pricetest dollars']);
        $francs = $this->save(['price' => 1000000, 'currency' => 'RWF', 'title' => 'Pricetest francs']);

        $this->get(route('properties.index', ['q' => 'Pricetest', 'max_price' => 2000000]))->assertSee($francs->title)->assertDontSee($dollars->title);
        $this->get(route('properties.index', ['q' => 'Pricetest', 'sort' => 'price_asc']))->assertSeeInOrder([$francs->title, $dollars->title]);
    }

    public function test_an_offer_in_dollars_is_kept_in_francs(): void
    {
        $p = $this->save(['price' => 3000, 'currency' => 'USD']);
        $client = User::where('role', 'client')->firstOrFail();
        $agent = User::where('role', 'agent')->firstOrFail();
        $p->update(['agent_id' => $agent->id]);

        $this->actingAs($client)->get(route('properties.show', $p))->assertSee('Your offer (USD)');
        $this->post(route('client.offers.store', $p), ['amount' => 2800, 'currency' => 'USD', 'payment_method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame(2800 * 1470.0, (float) Offer::latest('id')->firstOrFail()->amount);
        $this->get(route('client.offers'))->assertOk()->assertSee('USD 3,000 (about RWF 4,410,000)')->assertSee('RWF 4,116,000');
        $this->actingAs($agent)->get(route('agent.offers.index'))->assertOk()->assertSee('USD 3,000 (about RWF 4,410,000)');
    }

    public function test_changing_the_rate_updates_only_dollar_listings(): void
    {
        $dollars = $this->save(['price' => 3000, 'currency' => 'USD']);
        $francs = $this->save(['price' => 1000000, 'currency' => 'RWF']);

        $this->get(route('admin.settings'))->assertOk()->assertSee('RWF for 1 US dollar');
        $this->put(route('admin.settings.update'), ['usd_rate_mode' => 'fixed', 'usd_rate' => 1500])->assertSessionHasNoErrors();
        $this->assertSame(['3000.00', '4500000.00'], [$dollars->fresh()->price_usd, $dollars->fresh()->price]);
        $this->assertSame('1000000.00', $francs->fresh()->price);
        $this->put(route('admin.settings.update'), ['usd_rate' => 5])->assertSessionHasErrors('usd_rate');
    }
}
