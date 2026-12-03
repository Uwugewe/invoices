<?php

declare(strict_types=1);

namespace Tests\Unit\Invoicing\Domain;

use App\Invoicing\Domain\Correction\Enums\CorrectionType;
use App\Invoicing\Domain\Correction\Enums\LineChangeKind;
use App\Invoicing\Domain\Correction\Interfaces\LineChange;
use App\Invoicing\Domain\Correction\Services\CorrectionCalculator;
use App\Invoicing\Domain\Correction\ValueObjects\AddLine;
use App\Invoicing\Domain\Correction\ValueObjects\CorrectionChanges;
use App\Invoicing\Domain\Correction\ValueObjects\RemoveLine;
use App\Invoicing\Domain\Correction\ValueObjects\UpdateLine;
use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\Document\ValueObjects\Address;
use App\Invoicing\Domain\Document\ValueObjects\NetVatGross;
use App\Invoicing\Domain\Document\ValueObjects\Quantity;
use App\Invoicing\Domain\Document\ValueObjects\UnitNetPrice;
use App\Invoicing\Domain\InvariantViolation;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CorrectionCalculatorTest extends TestCase
{
    use DomainFixtures;

    private CorrectionCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new CorrectionCalculator;
    }

    /**
     * Example from the task: 10 pcs x 100 PLN net, 23% VAT.
     * K1: quantity -> 8, K2: price -> 90, K3: buyer address only. Each one builds on the previous.
     */
    #[Test]
    public function business_example_chain_of_three_corrections(): void
    {
        $original = $this->invoiceState($this->newLine('Towar', '10', '100.00'));
        $this->assertAmounts('1000.00', '230.00', '1230.00', $original->totals->total);

        $k1 = $this->calculator->calculate($original, $this->lineChanges(new UpdateLine(1, quantity: Quantity::of('8'))));

        self::assertSame(CorrectionType::Decrease, $k1->type);
        $this->assertAmounts('800.00', '184.00', '984.00', $k1->after->totals->total);
        $this->assertAmounts('-200.00', '-46.00', '-246.00', $k1->difference->total);
        self::assertCount(1, $k1->lineDifferences);
        self::assertSame(LineChangeKind::Modified, $k1->lineDifferences[0]->kind);

        $k2 = $this->calculator->calculate($k1->after, $this->lineChanges(new UpdateLine(1, unitNetPrice: UnitNetPrice::of('90.00'))));

        self::assertSame(CorrectionType::Decrease, $k2->type);
        self::assertSame('8', $k2->after->line(1)?->quantity->toString(), 'K2 must build on the state after K1.');
        $this->assertAmounts('720.00', '165.60', '885.60', $k2->after->totals->total);
        $this->assertAmounts('-80.00', '-18.40', '-98.40', $k2->difference->total);

        $newAddress = Address::of('ul. Nowa 10', '31-100', 'Kraków');
        $k3 = $this->calculator->calculate($k2->after, new CorrectionChanges(buyerAddress: $newAddress));

        self::assertSame(CorrectionType::NonFinancial, $k3->type);
        self::assertTrue($k3->buyerChanged());
        self::assertSame([], $k3->lineDifferences);
        self::assertTrue($k3->difference->isZero());
        self::assertTrue($k3->after->buyer->address->equals($newAddress));
        $this->assertAmounts('720.00', '165.60', '885.60', $k3->after->totals->total);

        // Earlier states are untouched (immutability): history can be read from each snapshot.
        $this->assertAmounts('1000.00', '230.00', '1230.00', $original->totals->total);
        $this->assertAmounts('800.00', '184.00', '984.00', $k1->after->totals->total);
        self::assertSame('ul. Krzywa 2', $k2->after->buyer->address->street);
    }

    #[Test]
    public function lines_can_be_added_and_removed(): void
    {
        $original = $this->invoiceState(
            $this->newLine('A', '2', '50.00', VatRate::Rate23),
            $this->newLine('B', '1', '10.00', VatRate::Rate8),
        );

        $outcome = $this->calculator->calculate($original, $this->lineChanges(
            new RemoveLine(2),
            new AddLine($this->newLine('C', '3', '5.00', VatRate::Rate5)),
        ));

        self::assertSame([1, 3], array_keys($outcome->after->lines), 'Added line gets a new position.');
        self::assertSame(4, $outcome->after->nextPosition);

        [$removed, $added] = $outcome->lineDifferences;
        self::assertSame(LineChangeKind::Removed, $removed->kind);
        self::assertSame(2, $removed->position);
        $this->assertAmounts('-10.00', '-0.80', '-10.80', $removed->difference);
        self::assertSame(LineChangeKind::Added, $added->kind);
        self::assertSame(3, $added->position);
        $this->assertAmounts('15.00', '0.75', '15.75', $added->difference);

        $this->assertAmounts('5.00', '-0.05', '4.95', $outcome->difference->total);
        $this->assertAmounts('-10.00', '-0.80', '-10.80', $outcome->difference->forRate(VatRate::Rate8));
        self::assertSame([VatRate::Rate8, VatRate::Rate5], $outcome->difference->rates());
        self::assertSame(CorrectionType::Increase, $outcome->type);
    }

    #[Test]
    public function positions_of_removed_lines_are_never_reused(): void
    {
        $original = $this->invoiceState($this->newLine('A', '1', '10.00'), $this->newLine('B', '1', '20.00'));
        $k1 = $this->calculator->calculate($original, $this->lineChanges(new RemoveLine(2)));

        $k2 = $this->calculator->calculate($k1->after, $this->lineChanges(new AddLine($this->newLine('C', '1', '30.00'))));
        self::assertSame([1, 3], array_keys($k2->after->lines));

        $this->expectViolation('line_not_found', fn () => $this->calculator->calculate(
            $k2->after,
            $this->lineChanges(new UpdateLine(2, quantity: Quantity::of('5'))),
        ));
    }

    #[Test]
    public function line_name_change_is_non_financial(): void
    {
        $original = $this->invoiceState($this->newLine('Towar', '1', '10.00'));

        $outcome = $this->calculator->calculate($original, $this->lineChanges(new UpdateLine(1, name: 'Towar (poprawiona nazwa)')));

        self::assertSame(CorrectionType::NonFinancial, $outcome->type);
        self::assertCount(1, $outcome->lineDifferences);
        self::assertTrue($outcome->lineDifferences[0]->difference->isZero());
    }

    #[Test]
    public function vat_rate_change_offset_by_price_is_neutral(): void
    {
        // 100.00 @ 23% = 123.00 gross; 113.89 @ 8% = 113.89 + 9.11 = 123.00 gross.
        $original = $this->invoiceState($this->newLine('Usługa', '1', '100.00', VatRate::Rate23));

        $outcome = $this->calculator->calculate($original, $this->lineChanges(
            new UpdateLine(1, unitNetPrice: UnitNetPrice::of('113.89'), vatRate: VatRate::Rate8),
        ));

        self::assertSame(CorrectionType::Neutral, $outcome->type);
        $this->assertAmounts('13.89', '-13.89', '0.00', $outcome->difference->total);
    }

    #[Test]
    public function correction_to_zero_removes_all_lines(): void
    {
        $original = $this->invoiceState($this->newLine('A', '1', '10.00'), $this->newLine('B', '2', '5.00'));

        $outcome = $this->calculator->calculate($original, $this->lineChanges(new RemoveLine(1), new RemoveLine(2)));

        self::assertSame([], $outcome->after->lines);
        self::assertTrue($outcome->after->totals->total->isZero());
        $this->assertAmounts('-20.00', '-4.60', '-24.60', $outcome->difference->total);
        self::assertSame(CorrectionType::Decrease, $outcome->type);
    }

    #[Test]
    public function correction_must_change_something(): void
    {
        $original = $this->invoiceState($this->newLine('Towar', '10', '100.00'));

        $this->expectViolation('correction_without_changes', fn () => $this->calculator->calculate($original, new CorrectionChanges));

        // Values identical to the current state are not a change either.
        $this->expectViolation('correction_without_changes', fn () => $this->calculator->calculate($original, new CorrectionChanges(
            buyerName: 'Nabywca S.A.',
            lineChanges: [new UpdateLine(1, quantity: Quantity::of('10.000'))],
        )));
    }

    #[Test]
    public function a_line_can_be_changed_only_once_per_correction(): void
    {
        $original = $this->invoiceState($this->newLine('Towar', '10', '100.00'));

        $this->expectViolation('duplicate_line_change', fn () => $this->calculator->calculate($original, $this->lineChanges(
            new UpdateLine(1, quantity: Quantity::of('5')),
            new RemoveLine(1),
        )));
    }

    #[Test]
    public function line_update_must_specify_a_field(): void
    {
        $original = $this->invoiceState($this->newLine('Towar', '10', '100.00'));

        $this->expectViolation('empty_line_change', fn () => $this->calculator->calculate($original, $this->lineChanges(new UpdateLine(1))));
    }

    private function lineChanges(LineChange ...$changes): CorrectionChanges
    {
        return new CorrectionChanges(lineChanges: array_values($changes));
    }

    private function assertAmounts(string $net, string $vat, string $gross, NetVatGross $amounts): void
    {
        self::assertSame(
            ['net' => $net, 'vat' => $vat, 'gross' => $gross],
            ['net' => $amounts->net->toString(), 'vat' => $amounts->vat->toString(), 'gross' => $amounts->gross->toString()],
        );
    }

    private function expectViolation(string $errorCode, callable $action): void
    {
        try {
            $action();
            self::fail(sprintf('Expected InvariantViolation "%s".', $errorCode));
        } catch (InvariantViolation $e) {
            self::assertSame($errorCode, $e->errorCode);
        }
    }
}
