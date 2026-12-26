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
        if ($id === '' || strlen($id) > 128 || preg_match('/[\x00-\x1f\x7f]/', $id) === 1) {
            throw new InvalidArgumentException('Admin record identifiers must be bounded and printable.');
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
}
