<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use App\Services\ExchangeRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The dollar rate follows the market once a day, and prices never break when the source does. */
class ExchangeRateTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.exchange_rate.enabled' => true]);
        cache()->flush();
        Http::preventStrayRequests();
        $this->property = Property::where('status', 'approved')->firstOrFail();
        $this->property->update(['price_usd' => 3000, 'price' => 4410000]);
    }

    private function source($rate, int $status = 200): void
    {
        Http::fake(['*' => Http::response(['date' => '2027-01-02', 'usd' => ['rwf' => $rate]], $status)]);
    }

    public function test_a_visit_updates_the_rate_once_a_day(): void
    {
        $this->source(1480.456);
        $changed = $this->property->fresh()->updated_at;

        $this->get('/')->assertOk();
        $this->assertSame(1480.46, Property::usdRate());
        $this->assertSame(['3000.00', '4441380.00'], [$this->property->fresh()->price_usd, $this->property->fresh()->price]);
        $this->assertEquals($changed, $this->property->fresh()->updated_at);

        $this->get('/')->assertOk();
        Http::assertSentCount(1);

        $this->travel(25)->hours();
        $this->get('/')->assertOk();
        Http::assertSentCount(2);
    }

    public function test_the_last_good_rate_stays_when_the_source_fails(): void
    {
        $this->source(null, 500);
        $this->get('/')->assertOk();
        $this->get('/')->assertOk(); // not tried again within the hour
        Http::assertSentCount(2); // both addresses, once
        $this->assertSame(1470.0, Property::usdRate());
        $this->assertSame('4410000.00', $this->property->fresh()->price);
    }

    public function test_strange_values_are_ignored(): void
    {
        foreach ([0, -5, 'abc', null, 1.48, 148000] as $value) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            $this->source($value);
            $this->assertFalse(ExchangeRate::refresh());
            $this->assertSame(1470.0, Property::usdRate());
        }
    }

    public function test_the_second_address_is_used_when_the_first_is_down(): void
    {
        Http::fake(['cdn.jsdelivr.net/*' => Http::response('', 503), '*.pages.dev/*' => Http::response(['usd' => ['rwf' => 1490]])]);
        $this->assertTrue(ExchangeRate::refresh());
        $this->assertSame(1490.0, Property::usdRate());
    }

    public function test_admin_can_fix_the_rate_and_go_back_to_live(): void
    {
        $this->source(1480);
        $this->actingAs(User::where('email', 'admin@terra.rw')->firstOrFail());

        $this->put(route('admin.settings.update'), ['usd_rate_mode' => 'fixed', 'usd_rate' => 1500])->assertSessionHasNoErrors();
        $this->get(route('admin.settings'))->assertOk()->assertSee('Fixed by admin.');
        $this->assertSame([1500.0, '4500000.00'], [Property::usdRate(), $this->property->fresh()->price]);
        Http::assertNothingSent();

        // the typed number is ignored once live is chosen
        $this->put(route('admin.settings.update'), ['usd_rate_mode' => 'live', 'usd_rate' => 1500])->assertSessionHasNoErrors();
        $this->assertSame([1480.0, '4440000.00'], [Property::usdRate(), $this->property->fresh()->price]);
        $this->get(route('admin.settings'))->assertOk()->assertSee('Live rate, last updated');
        Http::assertSentCount(1);

        $this->put(route('admin.settings.update'), ['usd_rate_mode' => 'other'])->assertSessionHasErrors('usd_rate_mode');
    }

    public function test_a_listing_without_a_photo_shows_the_terra_image(): void
    {
        $this->source(1480);
        $this->property->images()->delete();
        $this->property->update(['cover_image' => null]);
        $this->get(route('properties.show', $this->property))->assertOk()->assertSee('no-photo.svg');
        $this->assertFileExists(public_path('no-photo.svg'));
    }
}
