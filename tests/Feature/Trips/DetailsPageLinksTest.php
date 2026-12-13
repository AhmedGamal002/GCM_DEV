<?php

namespace Tests\Feature\Trips;

use App\Models\Asset;
use App\Models\Contractor;
use App\Models\User;
use App\Models\Vehicle;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Client notes PH03 rows 9, 10 and 20 — names on the details pages link to their own details pages, only for whoever
 * may open them (the page gets a null url otherwise and shows plain text). The pages draw in JS, so this checks the
 * urls each role is handed. One actor per test.
 */
class DetailsPageLinksTest extends TripTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private static function linkEntry(string $key, ?string $path): string
    {
        return '"'.$key.'":'.json_encode($path === null ? null : url($path));
    }

    // ── row 20: the trip's details ──────────────────────────────────

    #[DataProvider('staffRoles')]
    public function test_the_trip_details_link_what_the_role_may_open(string $property, bool $seesPurchaseOrders): void
    {
        $trip = $this->createAwaiting();

        $response = $this->actingAs($this->{$property}, 'web')->get("/app/trip/view/{$trip->id}")->assertOk();

        foreach ([
            'driver' => '/app/driver/view', 'vehicle' => '/app/vehicle/view', 'asset' => '/app/asset/view',
            'company' => '/app/company/view', 'project' => '/app/project/view', 'main_service' => '/app/main-service/view',
            'sub_service' => '/app/sub-service/view', 'facility' => '/app/facility/view', 'capacity' => '/app/asset-category/view',
        ] as $key => $path) {
            $response->assertSee(self::linkEntry($key, $path), false);
        }

        // Data entry has no access to the POs at all, so the PO number stays text for it.
        $response->assertSee(self::linkEntry('purchase_order', $seesPurchaseOrders ? '/app/po/view' : null), false);
    }

    public static function staffRoles(): array
    {
        return ['system admin' => ['admin', true], 'data entry' => ['dataEntry', false], 'auditor' => ['auditor', true]];
    }

    public function test_the_trip_details_put_the_last_update_under_the_title_and_call_the_card_attachments(): void
    {
        $trip = $this->createAwaiting();

        $this->actingAs($this->admin, 'web')->get("/app/trip/view/{$trip->id}")->assertOk()
            ->assertSee('id="tv-updated-by"', false)
            ->assertDontSee('data-row="updated"', false)
            ->assertSee(__('Attachments'));
    }

    // ── rows 9 and 10: the contractor's name on a driver / vehicle / asset ──

    #[DataProvider('contractorPages')]
    public function test_staff_get_the_contractors_page_on_a_driver_vehicle_and_asset(string $page): void
    {
        $id = match ($page) {
            'driver' => $this->driver->id,
            'vehicle' => $this->vehicle->id,
            'asset' => Asset::factory()->create()->id,
        };

        $this->actingAs($this->auditor, 'web')->get("/app/{$page}/view/{$id}")->assertOk()
            ->assertSee('contractor_view_url_base: '.json_encode(url('/app/contractor/view')), false);
    }

    public static function contractorPages(): array
    {
        return ['driver' => ['driver'], 'vehicle' => ['vehicle'], 'asset' => ['asset']];
    }

    public function test_a_contractor_user_gets_no_link_to_the_contractors_page(): void
    {
        $contractor = Contractor::factory()->create();
        $vehicle = Vehicle::factory()->create(['affiliation' => 'contractor', 'contractor_id' => $contractor->id]);
        $user = User::factory()->contractorUser($contractor)->create();

        $this->actingAs($user, 'web')->get("/app/vehicle/view/{$vehicle->id}")->assertOk()
            ->assertSee('contractor_view_url_base: null', false);
    }
}
