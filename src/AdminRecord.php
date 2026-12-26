<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Authorization\Context\TenantReference;
use InvalidArgumentException;

/** A record and tenant identity returned by an application-owned, tenant-scoped repository. */
final class AdminRecord
{
    /** @var array<string, mixed> */
    public readonly array $values;

    /** @param array<array-key, mixed> $values */
    public function __construct(
        #[\SensitiveParameter] public readonly string $id,
        public readonly ?TenantReference $tenant,
        array $values,
    ) {
        if (!self::isValidId($id)) {
            throw new InvalidArgumentException('Admin record identifiers must be bounded, printable and addressable as one URL segment.');
        }
        if (count($values) > 200) {
            throw new InvalidArgumentException('Admin records cannot contain more than 200 values.');
        }
        $checkedValues = [];
        foreach ($values as $key => $value) {
            if (!is_string($key) || preg_match('/\A[a-z][a-zA-Z0-9_.-]{0,127}\z/D', $key) !== 1
                || str_starts_with($key, '__gt_admin_')
            ) {
                throw new InvalidArgumentException('Admin record field names are invalid or reserved.');
            }
            $checkedValues[$key] = $value;
        }
        $this->values = $checkedValues;
    }

    /**
     * An id must fit one URL segment: bounded, printable, without path separators and distinct from the reserved
     * "new" route and the dot segments. Any other character is percent-encoded once in Admin links.
     */
    public static function isValidId(string $id): bool
    {
        return $id !== '' && strlen($id) <= 128 && !in_array($id, ['.', '..', 'new'], true)
            && preg_match('/[\x00-\x1f\x7f\/\\\\]/', $id) !== 1;
    }
}
