<?php

namespace App\Console\Commands;

use App\Support\Docs\OpenApi;
use Illuminate\Console\Command;

class ApiDocsCommand extends Command
{
    protected $signature = 'api:docs {--check : Fail if docs/openapi.json is out of date instead of writing it}';

    protected $description = 'Write the OpenAPI description of the API to docs/openapi.json';

    public function handle(OpenApi $openApi): int
    {
        $json = json_encode($openApi->build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
        $file = base_path('docs/openapi.json');

        if ($this->option('check')) {
            if (! is_file($file) || file_get_contents($file) !== $json) {
                $this->error('docs/openapi.json is out of date. Run: php artisan api:docs');

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        file_put_contents($file, $json);
        $this->info('Wrote docs/openapi.json ('.strlen($json).' bytes).');

        return self::SUCCESS;
    }
}
