<?php

namespace Tests\Feature;

use App\Models\Biller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardFilterTest extends TestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.url', null);
        $app['config']->set('database.connections.sqlite.database', ':memory:');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow('2026-12-17 12:00:00');

        // Create only the tables needed by the dashboard in the isolated database.
        Schema::create('users', function (Blueprint $table) {
            $table->id('user_id');
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('billers', function (Blueprint $table) {
            $table->id('biller_id');
            $table->string('biller_name');
            $table->timestamps();
        });
        Schema::create('bills', function (Blueprint $table) {
            $table->id('bill_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('biller_id');
            $table->decimal('amount', 10, 2);
            $table->date('due_date')->nullable();
            $table->string('payment_status');
            $table->timestamp('paid_at')->nullable();
            $table->string('tajuk_emel')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_months_filter_bills_and_payments_by_their_respective_dates(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $biller = Biller::create(['biller_name' => 'Example']);

        $addBill = function ($owner, $amount, $due, $created, $status = 'unpaid', $paid = null) use ($biller) {
            DB::table('bills')->insert([
                'user_id' => $owner->getKey(),
                'biller_id' => $biller->getKey(),
                'amount' => $amount,
                'due_date' => $due,
                'created_at' => $created,
                'updated_at' => $created,
                'payment_status' => $status,
                'paid_at' => $paid,
            ]);
        };

        $addBill($user, 100, '2026-10-12', '2026-09-30 10:00:00');
        $addBill($user, 25, null, '2026-10-31 23:59:59');
        $addBill($user, 50, '2026-11-01', '2026-10-01 00:00:00');
        $addBill($user, 80, '2026-11-05', '2026-11-01 00:00:00', 'paid', '2026-10-31 23:59:59');
        $addBill($user, 40, '2026-10-19', '2026-10-01 00:00:00', 'paid', '2026-11-01 00:00:00');
        $addBill($user, 12, '2026-12-25', '2026-12-01 00:00:00');
        $addBill($user, 7, '2025-10-12', '2025-10-01 00:00:00');
        $addBill($otherUser, 900, '2026-10-10', '2026-10-01 00:00:00');

        $this->actingAs($user);
        $this->get('/dashboard?month=2026-10')
            ->assertOk()
            ->assertViewHas('selectedMonth', '2026-10')
            ->assertViewHas('periodLabel', 'October 2026')
            ->assertViewHas('bills', fn ($bills) => $bills->count() === 3)
            ->assertViewHas('totalOutstanding', fn ($amount) => (float) $amount === 125.0)
            ->assertViewHas('totalPaid', fn ($amount) => (float) $amount === 80.0)
            ->assertViewHas('chartValues', fn ($values) => count($values) === 1 && (float) $values[0] === 125.0);

        $this->get('/dashboard?month=all')
            ->assertOk()
            ->assertViewHas('periodLabel', 'All Months')
            ->assertViewHas('bills', fn ($bills) => $bills->count() === 7)
            ->assertViewHas('totalOutstanding', fn ($amount) => (float) $amount === 194.0)
            ->assertViewHas('totalPaid', fn ($amount) => (float) $amount === 120.0);

        $this->get('/dashboard?month=2025-10')
            ->assertOk()
            ->assertViewHas('totalOutstanding', fn ($amount) => (float) $amount === 7.0)
            ->assertViewHas('totalPaid', fn ($amount) => (float) $amount === 0.0);

        $this->get('/dashboard?month=2026-11')
            ->assertOk()
            ->assertViewHas('bills', fn ($bills) => $bills->count() === 2)
            ->assertViewHas('totalPaid', fn ($amount) => (float) $amount === 40.0);

        foreach (['/dashboard', '/dashboard?month=2026-13', '/dashboard?month%5B%5D=all'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertViewHas('selectedMonth', '2026-12')
                ->assertViewHas('totalOutstanding', fn ($amount) => (float) $amount === 12.0);
        }
    }
}
