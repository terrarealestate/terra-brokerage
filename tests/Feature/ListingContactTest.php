<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingContactTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_phone_numbers_become_working_whatsapp_links(): void
    {
        foreach (['+250 796 511725', '0796511725', '796 511 725', '00250796511725'] as $phone) {
            $this->assertSame('https://wa.me/250796511725', whatsapp_url($phone));
        }
        $this->assertSame('https://wa.me/32470123456?text=Hi%20there', whatsapp_url('+32 470 12 34 56', 'Hi there'));
        $this->assertNull(whatsapp_url(null));
        $this->assertNull(whatsapp_url('12345'));
    }

    public function test_every_listing_has_whatsapp_to_its_agent_or_the_office(): void
    {
        Setting::put('company_phone', '+250 796 511725');
        $agent = User::where('role', 'agent')->firstOrFail();
        $agent->update(['phone' => '0788123456']);
        $property = Property::where('status', 'approved')->firstOrFail();

        $property->update(['agent_id' => null, 'partner_id' => null]);
        $this->get(route('properties.show', $property))->assertOk()->assertSee('Chat on WhatsApp')
            ->assertSee('https://wa.me/250796511725?text=', false)->assertSee(rawurlencode($property->reference));

        $property->update(['agent_id' => $agent->id]);
        $this->get(route('properties.show', $property))->assertOk()->assertSee('https://wa.me/250788123456?text=', false);
    }

    public function test_home_shows_latest_sale_and_rent_listings_without_repeating_featured_ones(): void
    {
        Property::query()->update(['is_featured' => false]);
        $this->get('/')->assertOk()->assertSee('Latest listings')->assertDontSee('Latest rentals')->assertDontSee('Featured properties');

        $newest = Property::published()->latest()->take(2)->get();
        $newest[0]->update(['is_featured' => true]);
        $newest[1]->update(['purpose' => 'sale']);
        $this->get('/')->assertOk()->assertSee('Featured properties')
            ->assertViewHas('featured', fn ($f) => $f->modelKeys() === [$newest[0]->id])
            ->assertViewHas('latest', fn ($l) => $l->contains($newest[1]) && ! $l->contains($newest[0]) && $l->count() === 6);
    }
}
