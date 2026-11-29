<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * The public demo ships its own complete dataset. The production seeders
     * (AdminSeeder, SettingsSeeder, Site_contentSeeder) are intentionally not
     * called: DemoSeeder creates the administrator and every storefront row
     * the demo needs, and `demo:reset` relies on this being the only entry
     * point so a reset can never half-apply two different datasets.
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
