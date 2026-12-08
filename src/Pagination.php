<?php
declare(strict_types=1);
namespace App;

/** Validated page parameters shared by reporting and search. */
final readonly class Pagination
{
    public function __construct(public int $page, public int $perPage)
    {
        if ($page < 1 || $page > 100000 || $perPage < 1 || $perPage > 100) {
            throw new ApiException(400, 'Invalid pagination');
        }
    }
    public static function fromQuery(array $query): self
    {
        $parse = static function (mixed $value): int {
            if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,5}$/D', $value)) {
                throw new ApiException(400, 'Invalid pagination');
            }
            return (int) $value;
        };
        return new self($parse($query['page'] ?? '1'), $parse($query['per_page'] ?? '20'));
    }
    public function offset(): int { return ($this->page - 1) * $this->perPage; }
    public function result(array $data, int $total): array
    {
        return ['page' => $this->page, 'per_page' => $this->perPage, 'total' => $total, 'total_pages' => (int) ceil($total / $this->perPage), 'data' => $data];
    }
}
