<?php

declare(strict_types=1);

namespace App\Http\Input;

use App\Domain\Exception\InvalidInputException;

final class ReferenceQueryParser
{
    public function parse(array $query): array
    {
        $errors = [];
        $values = [];
        foreach (['tenant_id', 'source_system', 'entity_type', 'entity_id'] as $key) {
            if (!isset($query[$key]) || !is_string($query[$key])) {
                $errors[$key] = $key . ' is required';
                continue;
            }
            $value = trim($query[$key]);
            if ($value === '') $errors[$key] = $key . ' is required';
            else $values[$key] = $value;
        }
        if ($errors !== []) throw new InvalidInputException('Invalid input', 400, null, $errors);
        return $values;
    }
}
