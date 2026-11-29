<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require_once __DIR__.'/database/seeders/DemoSeeder.php';

$seeder = new Database\Seeders\DemoSeeder();
$seeder->setContainer($app);
$seeder->run();
