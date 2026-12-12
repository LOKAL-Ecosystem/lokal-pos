<?php

namespace App\Console\Commands;

use App\Support\Integrity\IntegrityCheck;
use Illuminate\Console\Command;

class IntegrityCheckCommand extends Command
{
    protected $signature = 'integrity:check {--json : Print the result as JSON}';

    protected $description = 'Check that balances agree with the ledgers behind them (stock, loyalty points, payments)';

    public function handle(IntegrityCheck $check): int
    {
        $results = $check();
        $failed = array_filter($results, fn (array $result): bool => ! $result['ok']);

        if ($this->option('json')) {
            $this->line((string) json_encode(['ok' => $failed === [], 'checks' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $failed === [] ? self::SUCCESS : self::FAILURE;
        }

        foreach ($results as $name => $result) {
            $line = sprintf('%s  %s (%d checked)', $result['ok'] ? 'ok  ' : 'FAIL', $name, $result['checked']);
            $result['ok'] ? $this->info($line) : $this->error($line.': '.$result['problems'].' problem(s)');

            foreach ($result['examples'] as $example) {
                $this->line('       '.$example);
            }
        }

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
