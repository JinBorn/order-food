<?php

declare(strict_types=1);

namespace App\MealMenu;

use App\Shared\Exception\BusinessException;
use App\Shared\Exception\NotFoundException;
use App\Shared\Exception\ValidationException;

final readonly class SupplierService
{
    public function __construct(private SupplierRepository $suppliers) {}

    /** @return list<array<string,mixed>> */
    public function list(bool $enabledOnly = false): array
    {
        return array_map(static fn(Supplier $supplier): array => $supplier->toArray(), $this->suppliers->all($enabledOnly));
    }

    public function save(?int $id, string $name, string $note, int $userId): array
    {
        $name = trim($name);
        if ($name === '') {
            throw new ValidationException('供应商名称不能为空');
        }
        if ($this->suppliers->nameExists($name, $id)) {
            throw new BusinessException('供应商名称已存在');
        }

        if ($id === null) {
            return $this->suppliers->find($this->suppliers->insert($name, trim($note), $userId))?->toArray() ?? [];
        }

        if ($this->suppliers->find($id) === null) {
            throw new NotFoundException('供应商不存在');
        }
        $this->suppliers->update($id, $name, trim($note), $userId);

        return $this->suppliers->find($id)?->toArray() ?? [];
    }

    public function setStatus(int $id, int $status, int $userId): array
    {
        if (!in_array($status, [Supplier::STATUS_ENABLED, Supplier::STATUS_DISABLED], true)) {
            throw new ValidationException('供应商状态不合法');
        }
        if ($this->suppliers->find($id) === null) {
            throw new NotFoundException('供应商不存在');
        }
        $this->suppliers->setStatus($id, $status, $userId);

        return $this->suppliers->find($id)?->toArray() ?? [];
    }
}
