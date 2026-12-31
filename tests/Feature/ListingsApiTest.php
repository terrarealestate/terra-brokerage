<?php

namespace Tests\Feature;

use App\Models\Property;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GET /api/listings: used by Terra AI on www.terra.rw. */
class ListingsApiTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_returns_published_listings_only_and_filters_them(): void
    {
        $sale = Property::published()->where('purpose', 'sale')->firstOrFail();
        $hidden = Property::published()->whereKeyNot($sale->id)->firstOrFail();
        $hidden->update(['status' => 'draft']);

        $all = $this->getJson('/api/listings')->assertOk()->assertCookieMissing(config('session.cookie'))->json('data');
        $this->assertContains($sale->id, array_column($all, 'id'));
        $this->assertNotContains($hidden->id, array_column($all, 'id'));

        $row = collect($all)->firstWhere('id', $sale->id);
        $this->get($row['url'])->assertOk()->assertSee($sale->title);
        $this->assertSame(['id', 'title', 'url', 'image', 'purpose', 'type', 'location', 'district', 'price', 'bedrooms'], array_keys($row));

        $filtered = $this->getJson('/api/listings?purpose=sale&max_price='.$sale->price)->assertOk()->json('data');
        $this->assertNotEmpty($filtered);
        foreach ($filtered as $p) {
            $this->assertSame('sale', $p['purpose']);
            $this->assertLessThanOrEqual((float) $sale->price, $p['price']);
        }
        $this->getJson('/api/listings?purpose=other')->assertStatus(422);
    }
}
