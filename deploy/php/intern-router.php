<?php

// PM2 may retain the previous artisan process working directory on restart.
// Laravel's development router expects public/ as its working directory.
chdir(__DIR__.'/../../public');

return require __DIR__.'/../../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
