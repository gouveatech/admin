<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Demo;

use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\ResourcePage;
use GouveaTech\Admin\ResourceRepositoryInterface;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\FormBuilder\Submission\ValidatedData;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/** SQLite repository for generated fake records. Never point this demonstration at production data. */
final class DemoRepository implements ResourceRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function page(ResourceDefinition $resource, AdminRequestContext $context, GridQuery $query): ResourcePage
    {
        $tenant = $this->tenant($context);
        $where = ['tenant_id = :tenant'];
        $params = [':tenant' => $tenant];
        if ($query->state->search !== '') {
            $where[] = 'name LIKE :search ESCAPE \'\\\'';
            $params[':search'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query->state->search) . '%';
        }
        $status = $query->state->filters['status'] ?? null;
        if (is_string($status) && $status !== '') {
            $where[] = 'status = :status';
            $params[':status'] = $status;
        }
        $whereSql = implode(' AND ', $where);
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM demo_records WHERE ' . $whereSql);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $sorts = [];
        foreach ($query->state->sort as $columnId => $direction) {
            $column = $query->definition->column($columnId);
            if ($column !== null && in_array($column->field, ['name', 'status'], true)) {
                $sorts[] = $column->field . ' ' . $direction;
            }
        }
        $orderBy = $sorts === [] ? 'name ASC' : implode(', ', $sorts);
        $offset = ($query->state->page - 1) * $query->state->perPage;
        $sql = 'SELECT id, tenant_id, name, status FROM demo_records WHERE ' . $whereSql
            . ' ORDER BY ' . $orderBy . ' LIMIT :limit OFFSET :offset';
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue($key, $value, PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $query->state->perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        $records = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $records[] = $this->record($row);
        }

        return new ResourcePage($records, $total, $query->state->page, $query->state->perPage);
    }

    public function find(ResourceDefinition $resource, AdminRequestContext $context, string $id): ?AdminRecord
    {
        $statement = $this->pdo->prepare('SELECT id, tenant_id, name, status FROM demo_records WHERE tenant_id = :tenant AND id = :id');
        $statement->execute([':tenant' => $this->tenant($context), ':id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->record($row) : null;
    }

    public function create(ResourceDefinition $resource, AdminRequestContext $context, ValidatedData $data): AdminRecord
    {
        $name = $data->string('name');
        $status = $data->string('status');
        if ($name === null || $status === null) {
            throw new InvalidArgumentException('Required demo values were not validated.');
        }
        $id = bin2hex(random_bytes(8));
        $tenant = $this->tenant($context);
        $statement = $this->pdo->prepare('INSERT INTO demo_records (id, tenant_id, name, status) VALUES (:id, :tenant, :name, :status)');
        $statement->execute([':id' => $id, ':tenant' => $tenant, ':name' => $name, ':status' => $status]);

        return new AdminRecord($id, new TenantReference('text', $tenant), ['name' => $name, 'status' => $status]);
    }

    public function update(ResourceDefinition $resource, AdminRequestContext $context, string $id, ValidatedData $data): ?AdminRecord
    {
        $name = $data->string('name');
        $status = $data->string('status');
        if ($name === null || $status === null) {
            throw new InvalidArgumentException('Required demo values were not validated.');
        }
        $tenant = $this->tenant($context);
        $statement = $this->pdo->prepare('UPDATE demo_records SET name = :name, status = :status WHERE tenant_id = :tenant AND id = :id');
        $statement->execute([':name' => $name, ':status' => $status, ':tenant' => $tenant, ':id' => $id]);

        return $statement->rowCount() === 1 ? $this->find($resource, $context, $id) : null;
    }

    public function delete(ResourceDefinition $resource, AdminRequestContext $context, string $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM demo_records WHERE tenant_id = :tenant AND id = :id');
        $statement->execute([':tenant' => $this->tenant($context), ':id' => $id]);

        return $statement->rowCount() === 1;
    }

    public function close(AdminRequestContext $context, string $id): bool
    {
        $statement = $this->pdo->prepare('UPDATE demo_records SET status = :status WHERE tenant_id = :tenant AND id = :id');
        $statement->execute([':status' => 'closed', ':tenant' => $this->tenant($context), ':id' => $id]);

        return $statement->rowCount() === 1;
    }

    public function countOpen(AdminRequestContext $context): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM demo_records WHERE tenant_id = :tenant AND status = :status');
        $statement->execute([':tenant' => $this->tenant($context), ':status' => 'open']);

        return (int) $statement->fetchColumn();
    }

    /** @return list<AdminRecord> */
    public function search(AdminRequestContext $context, string $query): array
    {
        $statement = $this->pdo->prepare('SELECT id, tenant_id, name, status FROM demo_records WHERE tenant_id = :tenant AND name LIKE :search ESCAPE \'\\\' ORDER BY name LIMIT 20');
        $statement->execute([
            ':tenant' => $this->tenant($context),
            ':search' => '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%',
        ]);
        $records = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (is_array($row)) {
                $records[] = $this->record($row);
            }
        }

        return $records;
    }

    private function tenant(AdminRequestContext $context): string
    {
        $tenant = $context->authorization->tenant;
        if ($tenant === null || $tenant->type !== 'text') {
            throw new RuntimeException('The demo repository requires a trusted text tenant.');
        }

        return $tenant->value;
    }

    /** @param array<array-key, mixed> $row */
    private function record(array $row): AdminRecord
    {
        $id = $row['id'] ?? null;
        $tenantId = $row['tenant_id'] ?? null;
        $name = $row['name'] ?? null;
        $status = $row['status'] ?? null;
        if (!is_string($id) || !is_string($tenantId) || !is_string($name) || !is_string($status)) {
            throw new RuntimeException('The demo database row is malformed.');
        }

        return new AdminRecord(
            $id,
            new TenantReference('text', $tenantId),
            ['name' => $name, 'status' => $status],
        );
    }
}
