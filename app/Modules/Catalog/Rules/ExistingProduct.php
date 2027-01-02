<?php

namespace App\Modules\Catalog\Rules;

use App\Modules\Catalog\Models\Product;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Validation\Validator;

/** One lookup for all the rows sharing a wildcard rule, with the usual per-row exists errors. */
final class ExistingProduct implements ValidationRule, ValidatorAwareRule
{
    private ?Validator $validator = null;

    private array $found = [];

    public function __construct(private readonly string $path) {}

    public function setValidator(Validator $validator): static
    {
        if ($this->validator !== $validator) {
            $this->validator = $validator;
            $ids = collect(data_get($validator->getData(), $this->path, []))
                ->filter(fn ($id) => self::validId($id))->map(fn ($id) => (int) $id)->unique();
            $this->found = $ids->chunk(500)->flatMap(fn ($chunk) => Product::whereIn('id', $chunk)->pluck('id'))->flip()->all();
        }

        return $this;
    }

    private static function validId(mixed $id): bool
    {
        return (is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT) !== false;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::validId($value) || ! isset($this->found[(int) $value])) {
            $this->validator->addFailure($attribute, 'Exists', ['products', 'id']);
        }
    }
}
