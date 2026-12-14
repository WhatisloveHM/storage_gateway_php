<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Psr\Log\AbstractLogger;
use Stringable;

final class StderrJsonLogger extends AbstractLogger
{
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $record = [
            'level' => (string) $level,
            'message' => (string) $message,
            'context' => $this->normalizeContext($context),
            'timestamp' => gmdate('c'),
        ];
        file_put_contents('php://stderr', json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL);
    }

    private function normalizeContext(array $context): array
    {
        $result = [];
        foreach ($context as $key => $value) {
            $result[(string) $key] = $value instanceof Stringable ? (string) $value : $value;
        }
        return $result;
    }
}
