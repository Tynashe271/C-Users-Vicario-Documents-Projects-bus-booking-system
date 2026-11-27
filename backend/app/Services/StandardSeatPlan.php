<?php

namespace App\Services;

use App\Models\Bus;
use Illuminate\Support\Facades\DB;

/**
 * Gives a bus a plain seat plan (rows of 2–5 seats, numbered 1A, 1B, …) so an operator can sell
 * it straight away. Operators who need a custom plan still apply a seat layout afterwards.
 */
class StandardSeatPlan
{
    public const MIN_SEATS_PER_ROW = 2;

    public const MAX_SEATS_PER_ROW = 5;

    public function apply(Bus $bus, int $seatsPerRow): void
    {
        $seatsPerRow = max(self::MIN_SEATS_PER_ROW, min(self::MAX_SEATS_PER_ROW, $seatsPerRow));
        $letters = str_split(substr('ABCDE', 0, $seatsPerRow));

        DB::transaction(function () use ($bus, $letters, $seatsPerRow): void {
            for ($index = 0; $index < $bus->seat_capacity; $index++) {
                $row = intdiv($index, $seatsPerRow) + 1;
                $column = $index % $seatsPerRow;
                $bus->seats()->firstOrCreate(
                    ['number' => $row.$letters[$column]],
                    ['type' => 'standard', 'row' => $row, 'column' => $column + 1, 'position' => $this->position($column, $seatsPerRow), 'active' => true],
                );
            }
        });
    }

    private function position(int $column, int $seatsPerRow): string
    {
        if ($column === 0 || $column === $seatsPerRow - 1) {
            return 'window';
        }

        return 'aisle';
    }
}
