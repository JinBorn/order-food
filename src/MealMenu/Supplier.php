<?php

declare(strict_types=1);

namespace App\MealMenu;

use function is_numeric;

final readonly class Supplier
{
    public const STATUS_DISABLED = 0;
    public const STATUS_ENABLED = 1;

    public function __construct(
        public int $id,
        public string $name,
        public int $status,
        public string $note = '',
    ) {}

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) ($row['id'] ?? 0),
            (string) ($row['name'] ?? ''),
            is_numeric($row['status'] ?? null) ? (int) $row['status'] : self::STATUS_ENABLED,
            (string) ($row['note'] ?? ''),
        );
    }

    /** @return array{id:int,name:string,status:int,note:string,is_enabled:bool} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status,
            'note' => $this->note,
            'is_enabled' => $this->status === self::STATUS_ENABLED,
        ];
    }
}
