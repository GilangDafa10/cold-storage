<?php

// Compile into temporary files and lint the PHP; view:cache alone does not lint it.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\View\Factory;
use Illuminate\View\Compilers\BladeCompiler;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Resolving the view factory registers icon component aliases used by templates.
$app->make(Factory::class);
$compiler = $app->make(BladeCompiler::class);
$target = $argv[1] ?? $app->resourcePath('views');
$files = is_dir($target)
    ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS))
    : [new SplFileInfo($target)];
$temporary = tempnam(sys_get_temp_dir(), 'wms-blade-lint-');
if ($temporary === false) {
    throw new RuntimeException('Cannot create temporary lint file.');
}
$failed = 0;
$checked = 0;
try {
    foreach ($files as $file) {
        if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }
        $checked++;
        try {
            file_put_contents($temporary, $compiler->compileString(file_get_contents($file->getPathname())));
            $output = [];
            $status = 0;
            exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($temporary).' 2>&1', $output, $status);
            if ($status !== 0) {
                throw new RuntimeException(implode("\n", $output));
            }
        } catch (Throwable $exception) {
            $failed++;
            fwrite(STDERR, $file->getPathname().': '.$exception->getMessage()."\n");
        }
    }
} finally {
    unlink($temporary);
}
printf("Blade syntax: %d checked, %d failed.\n", $checked, $failed);
exit($checked > 0 && $failed === 0 ? 0 : 1);
