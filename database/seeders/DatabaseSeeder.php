<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            UserSeeder::class,
            PhaseTwoSeeder::class, // Creates academic periods first
            DepartmentProgramSeeder::class, // Now can reference academic periods
            DemoDataSeeder::class, // Depends on PhaseTwoSeeder
            StudentDashboardCapSeeder::class, // Six student to-dos + six announcements for capped-hint demos
            // BulkFiftySeeder::class, // Permanently disabled - HostForge deployment sync issues
            // BulkFiftyTwoSeeder::class,
            // FiftyTopUpSeeder::class,
            // FiftyTopUpTwoSeeder::class,
            NotificationSeeder::class,
            AaSyncLogSeeder::class,
            AiRuleSeeder::class,
            AiChatbotSeeder::class,
            ExamIntegrityRuleSeeder::class,
            CurriculumGradingTemplateSeeder::class,
        ]);
    }
}
