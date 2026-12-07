<?php

final class EscrowHeldTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteHearthCoin.php');
        self::require_module('HearthWriteEscrowHeld.php');
    }

    /**
     * @dataProvider remaining_cases
     * @param array<string,mixed> $row
     */
    public function test_row_remaining(array $row, int $expected): void {
        $this->assertSame($expected, hw_hearthcoin_escrow_row_remaining($row));
    }

    /**
     * @return array<string, array{array<string,mixed>, int}>
     */
    public static function remaining_cases(): array {
        return [
            'single stake' => [
                ['amount' => 10],
                10,
            ],
            'negative amount' => [
                ['amount' => -4],
                0,
            ],
            'full pool' => [
                [
                    'amount' => 10,
                    'meta_json' => '{"pool":1,"per_slot":5,"slots":2,"released_slots":0,"refunded_slots":0}',
                ],
                10,
            ],
            'partial pool keeps unsettled slots' => [
                [
                    'amount' => 30,
                    'meta_json' => '{"pool":1,"per_slot":10,"slots":3,"released_slots":1,"refunded_slots":1}',
                ],
                10,
            ],
            'settled pool is empty' => [
                [
                    'amount' => 20,
                    'meta_json' => '{"pool":1,"per_slot":10,"slots":2,"released_slots":1,"refunded_slots":1}',
                ],
                0,
            ],
            'pool without slot math and nothing settled uses the column' => [
                [
                    'amount' => 15,
                    'meta' => ['pool' => 1],
                ],
                15,
            ],
            'partial pool without slot math is not guessed' => [
                [
                    'amount' => 15,
                    'meta' => ['pool' => 1, 'released_slots' => 1],
                ],
                0,
            ],
        ];
    }
}
