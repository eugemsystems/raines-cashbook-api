<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * A believable small business for demos and front-end work: one owner, one business, ~3 months of sales and expenses.
 * `php artisan db:seed --class=DemoSeeder`. Never runs in production. Idempotent: skips if the demo user exists.
 * Sign in as demo@example.test with the password printed below (a throwaway, local value).
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'michael@eugemai.com';

    public const PASSWORD = 'Str@wberry14';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('The demo seeder never runs in production.');
        }

        if (User::query()->where('email', self::EMAIL)->exists()) {
            return;
        }

        $this->call([BusinessTaxonomySeeder::class, ProductContentSeeder::class]);

        $user = User::factory()->create(['name' => 'Michael Megue', 'email' => self::EMAIL, 'password' => Hash::make(self::PASSWORD), 'email_verified_at' => now()]);
        $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Eugem Ai']);
        $book = Book::query()->forBusiness($business)->firstOrFail();
        $entries = app(EntryService::class);
        mt_srand(42); // the same demo every time

        $customers = ['Chipo Ncube', 'Tendai Moyo', 'Rudo Banda', 'Farai Dube', 'Kudzi Sibanda'];
        $suppliers = ['Moyo Traders', 'City Wholesale', 'FuelCo'];

        for ($day = 90; $day >= 0; $day--) {
            $date = now()->subDays($day);

            if ($date->isSunday()) {
                continue;
            }

            for ($i = 0, $sales = mt_rand(1, 4); $i < $sales; $i++) {
                $entries->create($business, $user, $book, ['type' => 'in', 'amount' => (string) (mt_rand(500, 12000) / 100), 'entry_at' => $date->toDateString(), 'remarks' => 'Sale', 'contact' => ['name' => $customers[array_rand($customers)]]], null, 'seed');
            }

            if (mt_rand(1, 3) === 1) {
                $entries->create($business, $user, $book, ['type' => 'out', 'amount' => (string) (mt_rand(1000, 9000) / 100), 'entry_at' => $date->toDateString(), 'remarks' => 'Stock purchase', 'contact' => ['name' => $suppliers[array_rand($suppliers)]]], null, 'seed');
            }
        }

        $this->command?->info('Michael Megue: '.self::EMAIL.' / '.self::PASSWORD);
    }
}
