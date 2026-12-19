<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminPortalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'admin_test',
            'database.connections.admin_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        $this->withoutVite();
        foreach ([
            '2014_10_12_000000_create_users_table',
            '2026_07_31_130742_create_linked_accounts_table',
            '2026_07_31_130747_create_billers_table',
            '2026_07_31_130753_create_bills_table',
            '2026_10_29_125010_create_user_billers_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_portal_renders_empty_and_populated_and_manages_billers(): void
    {
        $this->get('/admin-portal')->assertOk()->assertSee('No billers configured yet');
        $input = ['biller_name' => 'Example', 'email' => 'billing@example.com', 'category' => 'Service'];
        $this->from('/admin-portal')->post('/admin/billers', $input)->assertRedirect('/admin-portal');
        $biller = DB::table('billers')->sole();
        $this->assertSame('active', $biller->status);
        $this->assertSame($input['email'], $biller->sender_email);
        $this->assertNotNull($biller->created_at);
        $this->assertNotNull($biller->updated_at);

        $this->get('/admin-portal')->assertOk()
            ->assertSee('editBillerModal'.$biller->biller_id)
            ->assertSee('billing@example.com')
            ->assertDontSee('amount_regex')->assertDontSee('date_regex')->assertDontSee('data-regex');

        $url = '/admin/billers/'.$biller->biller_id;
        $this->travel(1)->minute();
        $this->put($url, [
            'biller_name' => 'Updated', 'email' => 'new@example.com', 'category' => 'Utility',
            'status' => 'disabled', 'amount_regex' => 'ignored', 'date_regex' => 'ignored',
        ])->assertSessionHas('success');
        $updated = DB::table('billers')->where('biller_id', $biller->biller_id)->sole();
        $this->assertSame('Updated', $updated->biller_name);
        $this->assertSame('new@example.com', $updated->sender_email);
        $this->assertSame('Utility', $updated->category);
        $this->assertSame('active', $updated->status);
        $this->assertSame($biller->created_at, $updated->created_at);
        $this->assertGreaterThan($biller->updated_at, $updated->updated_at);

        DB::table('user_billers')->insert(['user_id' => auth()->id(), 'biller_id' => $biller->biller_id]);
        $this->delete($url)->assertSessionHas('success');
        $this->assertDatabaseCount('billers', 0);
        $this->assertDatabaseCount('user_billers', 0);
        $this->get('/admin-portal')->assertOk()->assertSee('No billers configured yet');
    }

    public function test_invalid_biller_data_is_rejected_on_create_and_update(): void
    {
        $invalid = ['biller_name' => '', 'email' => 'invalid', 'category' => 'Unknown'];
        $this->post('/admin/billers', $invalid)->assertSessionHasErrors(array_keys($invalid));
        $this->assertDatabaseCount('billers', 0);
        $row = ['biller_id' => 42, 'biller_name' => 'Example', 'sender_email' => 'billing@example.com', 'category' => 'Service'];
        DB::table('billers')->insert($row);
        $this->put('/admin/billers/42', $invalid)->assertSessionHasErrors(array_keys($invalid));
        $this->assertDatabaseHas('billers', $row);
    }
}
