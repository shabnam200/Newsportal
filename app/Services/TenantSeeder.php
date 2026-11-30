<?php

namespace App\Services;

use App\Models\Portal;

/**
 * Fills a tenant database with its first rows. Safe to run again (every step checks first), so it is
 * also run by `php artisan tenants:migrate` and by "Create / repair tenant database".
 * To reuse this code for a different system, write your own class with a seed() method
 * and set it in config/tenancy.php ('seeder').
 */
class TenantSeeder
{
    public function seed($connection, Portal $portal): void
    {
        $this->seedAppConfig($connection, $portal);
        $this->seedEditor($connection, $portal);
        $this->backfillNewsPublishers($connection, $portal);
    }

    private function seedAppConfig($connection, Portal $portal): void
    {
        if ($connection->table('app_config')->exists()) {
            return;
        }

        $connection->table('app_config')->insert([
            'id' => 1,
            'time_zone' => config('tenancy.default_time_zone', 'Asia/Dhaka'),
            'portal_name' => mb_substr($portal->portal_name, 0, 50),
            'email' => $portal->editor_email,
            'contact' => $portal->editor_mobile,
            'last_modifier' => 0,
        ]);
    }

    /**
     * The portal's owner is the first user of the tenant `users` table, and is also copied into the main
     * `users` table (tagged with this portal's id). Later users the owner adds go to both tables too.
     */
    private function seedEditor($connection, Portal $portal): void
    {
        app(PortalUserService::class)->ensureOwner($connection, $portal);
    }

    /** Link legacy unassigned news to this tenant's owner after the owner row is ensured. */
    private function backfillNewsPublishers($connection, Portal $portal): void
    {
        $ownerId = $connection->table('users')
            ->where('user_mobile', $portal->editor_mobile)
            ->where('user_type', PortalUserService::TYPE_OWNER)
            ->value('id');

        if ($ownerId) {
            $connection->table('news_common_info')
                ->where('news_publisher', 0)
                ->update(['news_publisher' => (int) $ownerId]);
        }
    }
}
