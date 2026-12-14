<?php

declare(strict_types=1);

namespace App\Http\Input;

use App\Domain\Exception\InvalidInputException;

final class ReferenceBodyParser
{
    public function parse(string $rawBody): array
    {
        try { $data = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new InvalidInputException('Invalid JSON', 400); }
        if (!is_array($data) || array_is_list($data)) throw new InvalidInputException('JSON body must be an object', 400);

        $errors = [];
        $values = [];
        foreach (['tenantId', 'sourceSystem', 'entityType', 'entityId'] as $key) {
            if (!array_key_exists($key, $data) || !is_string($data[$key])) {
                $errors[$key] = $key . ' is required and must be a string';
                continue;
            }
            $value = trim($data[$key]);
            if ($value === '') $errors[$key] = $key . ' is required';
            else $values[$key] = $value;
        }
        if ($errors !== []) throw new InvalidInputException('Invalid input', 400, null, $errors);
        return $values;
    }
}
