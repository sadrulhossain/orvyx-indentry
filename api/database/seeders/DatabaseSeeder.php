<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesSeeder::class,
            // Each module seeds its own permissions + menu rows. Add new module seeders here.
            DashboardModuleSeeder::class,
            SettingsModuleSeeder::class,
            AccessModuleSeeder::class,
            AuditModuleSeeder::class,
            NotificationsModuleSeeder::class,
            NumberSeriesModuleSeeder::class,
            MasterDataModuleSeeder::class,
            PartiesModuleSeeder::class,
            CatalogueModuleSeeder::class,
            CrmModuleSeeder::class,
            QuotationsModuleSeeder::class,
            ApprovalsModuleSeeder::class,
            OrdersModuleSeeder::class,
            ShipmentsModuleSeeder::class,
            CommissionModuleSeeder::class,
            CommissionBillingModuleSeeder::class,
            AfterShipmentModuleSeeder::class,
            ReportsModuleSeeder::class,
            NumberSeriesModuleSeeder::class,
            // <make:module seeders> new module seeders are added above this line
            SuperadminSeeder::class,
            OauthClientSeeder::class,
        ]);
    }
}
