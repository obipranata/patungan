<?php

namespace App\Services;

use DomainException;

class ReceiptExtraction
{
    public static function schema(): array
    {
        $text = ['type' => ['string', 'null']];
        $money = ['type' => ['integer', 'null'], 'minimum' => 0];
        $line = self::object([
            'name' => $text, 'quantity' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 4294967295],
            'unit_price' => $money, 'total_price' => $money,
        ]);

        return self::object([
            'merchant_name' => $text, 'currency' => $text,
            'items' => ['type' => 'array', 'items' => $line, 'minItems' => 1],
            'subtotal' => $money, 'tax' => $money, 'service_charge' => $money,
            'service_charge_type' => ['type' => 'string', 'enum' => ['flat', 'percentage', 'unknown']],
            'discount' => $money, 'grand_total' => $money,
        ]);
    }

    private static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }

    public static function validate(mixed $data): array
    {
        $schema = self::schema();
        self::checkFields($data, $schema['properties']);
        if (! in_array($data->currency, [null, 'IDR'], true)) {
            throw new DomainException('Patungan hanya mendukung struk dalam rupiah.');
        }
        $items = [];
        foreach ($data->items as $item) {
            self::checkFields($item, $schema['properties']['items']['items']['properties']);
            $items[] = (array) $item;
        }

        return ['items' => $items] + (array) $data;
    }

    private static function checkFields(mixed $value, array $fields): void
    {
        $error = 'Data struk tidak lengkap atau tidak valid. Coba lagi atau gunakan input manual.';
        if (! is_object($value) || count((array) $value) !== count($fields)) {
            throw new DomainException($error);
        }
        foreach ($fields as $name => $rule) {
            if (! property_exists($value, $name)) {
                throw new DomainException($error);
            }
            $field = $value->$name;
            $valid = match (true) {
                isset($rule['enum']) => in_array($field, $rule['enum'], true),
                $rule['type'] === 'array' => is_array($field) && count($field) >= $rule['minItems'],
                $field === null => true,
                isset($rule['minimum']) => is_int($field) && $field >= $rule['minimum'] && $field <= ($rule['maximum'] ?? PHP_INT_MAX),
                default => is_string($field) && mb_strlen($field) <= 255,
            };
            if (! $valid) {
                throw new DomainException($error);
            }
        }
    }
}
