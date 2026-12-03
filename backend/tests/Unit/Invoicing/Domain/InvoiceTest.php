<?php

declare(strict_types=1);

namespace Tests\Unit\Invoicing\Domain;

use App\Invoicing\Domain\Correction\Entities\Correction;
use App\Invoicing\Domain\Correction\Enums\CorrectionType;
use App\Invoicing\Domain\Correction\ValueObjects\CorrectionChanges;
use App\Invoicing\Domain\Correction\ValueObjects\UpdateLine;
use App\Invoicing\Domain\Document\ValueObjects\Address;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
use App\Invoicing\Domain\Document\ValueObjects\Quantity;
use App\Invoicing\Domain\Document\ValueObjects\UnitNetPrice;
use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Invoice\Entities\Invoice;
use App\Invoicing\Domain\Invoice\Exceptions\RevisionConflict;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InvoiceTest extends TestCase
{
    use DomainFixtures;

    private InMemoryDocumentNumbers $numbers;

    protected function setUp(): void
    {
        $this->numbers = new InMemoryDocumentNumbers;
    }

    #[Test]
    public function issued_invoice_gets_the_next_number_in_its_monthly_series(): void
    {
        $first = $this->issueInvoice($this->numbers, [$this->newLine('Towar', '10', '100.00')], '2026-12-01', 100);
        $second = $this->issueInvoice($this->numbers, [$this->newLine('Towar', '1', '1.00')], '2026-12-15', 101);
        $nextMonth = $this->issueInvoice($this->numbers, [$this->newLine('Towar', '1', '1.00')], '2027-01-02', 102);

        self::assertSame('FV/2026/12/000001', $first->number->value);
        self::assertSame('FV/2026/12/000002', $second->number->value);
        self::assertSame('FV/2027/01/000001', $nextMonth->number->value);
        self::assertSame(0, $first->revision());
        self::assertSame('1230.00', $first->currentState()->totals->total->gross->toString());
    }

    #[Test]
    public function invoice_without_lines_does_not_consume_a_number(): void
    {
        $this->expectViolation('invoice_without_lines', fn () => $this->issueInvoice($this->numbers, []));

        self::assertSame(0, $this->numbers->issued);
    }

    /**
     * Example from the task, issued through the aggregate: K1 quantity -> 8, K2 price -> 90, K3 buyer address.
     */
    #[Test]
    public function business_example_through_the_aggregate(): void
    {
        $invoice = $this->issueInvoice($this->numbers, [$this->newLine('Towar', '10', '100.00')]);

        $k1 = $this->correct($invoice, 1, 0, new CorrectionChanges(lineChanges: [new UpdateLine(1, quantity: Quantity::of('8'))]));
        $k2 = $this->correct($invoice, 2, 1, new CorrectionChanges(lineChanges: [new UpdateLine(1, unitNetPrice: UnitNetPrice::of('90.00'))]));
        $newAddress = Address::of('ul. Nowa 10', '31-100', 'Kraków');
        $k3 = $this->correct($invoice, 3, 2, new CorrectionChanges(buyerAddress: $newAddress));

        self::assertSame([1, 2, 3], [$k1->revision, $k2->revision, $k3->revision]);
        self::assertSame(
            ['KOR/2026/12/000001', 'KOR/2026/12/000002', 'KOR/2026/12/000003'],
            [$k1->number->value, $k2->number->value, $k3->number->value],
        );
        self::assertSame(
            [CorrectionType::Decrease, CorrectionType::Decrease, CorrectionType::NonFinancial],
            [$k1->type(), $k2->type(), $k3->type()],
        );
        self::assertSame('-246.00', $k1->outcome->difference->total->gross->toString());
        self::assertSame('-98.40', $k2->outcome->difference->total->gross->toString());

        foreach ([$k1, $k2, $k3] as $correction) {
            self::assertTrue($correction->invoiceId->equals($invoice->id), 'Every correction points to the original invoice.');
        }

        self::assertTrue($k2->outcome->before->hasSameContentAs($k1->state()), 'K2 builds on the state after K1.');
        self::assertTrue($k3->outcome->before->hasSameContentAs($k2->state()), 'K3 builds on the state after K2.');

        self::assertSame(3, $invoice->revision());
        self::assertSame('885.60', $invoice->currentState()->totals->total->gross->toString());
        self::assertTrue($invoice->currentState()->buyer->address->equals($newAddress));
        self::assertSame('FV/2026/12/000001', $invoice->number->value, 'The invoice keeps its own number.');
    }

    #[Test]
    public function correction_prepared_for_an_older_revision_is_rejected(): void
    {
        $invoice = $this->issueInvoice($this->numbers, [$this->newLine('Towar', '10', '100.00')]);
        $this->correct($invoice, 1, 0, new CorrectionChanges(lineChanges: [new UpdateLine(1, quantity: Quantity::of('8'))]));
        $issuedBefore = $this->numbers->issued;

        try {
            // A second user still sees revision 0.
            $this->correct($invoice, 2, 0, new CorrectionChanges(lineChanges: [new UpdateLine(1, quantity: Quantity::of('5'))]));
            self::fail('Expected RevisionConflict.');
        } catch (RevisionConflict $conflict) {
            self::assertSame(0, $conflict->expectedRevision);
            self::assertSame(1, $conflict->currentRevision);
        }

        self::assertSame(1, $invoice->revision());
        self::assertSame('8', $invoice->currentState()->line(1)?->quantity->toString());
        self::assertSame($issuedBefore, $this->numbers->issued, 'A rejected correction must not consume a number.');
    }

    #[Test]
    public function correction_cannot_be_dated_before_the_invoice(): void
    {
        $invoice = $this->issueInvoice($this->numbers, [$this->newLine('Towar', '10', '100.00')], '2026-12-01');

        $this->expectViolation('correction_before_invoice', fn () => $invoice->correct(
            $this->documentId(1),
            0,
            CalendarDate::of('2026-11-30'),
            null,
            new CorrectionChanges(lineChanges: [new UpdateLine(1, quantity: Quantity::of('8'))]),
            $this->numbers,
        ));

        self::assertSame(0, $invoice->revision());
        self::assertSame(1, $this->numbers->issued);
    }

    #[Test]
    public function correction_without_changes_does_not_consume_a_number(): void
    {
        $invoice = $this->issueInvoice($this->numbers, [$this->newLine('Towar', '10', '100.00')]);

        $this->expectViolation('correction_without_changes', fn () => $this->correct($invoice, 1, 0, new CorrectionChanges));

        self::assertSame(0, $invoice->revision());
        self::assertSame(1, $this->numbers->issued);
    }

    #[Test]
    public function invoice_from_persistence_continues_the_chain(): void
    {
        $state = $this->invoiceState($this->newLine('Towar', '8', '90.00'));
        $invoice = Invoice::fromPersistence(
            $this->documentId(100),
            $this->accountId(),
            DocumentNumber::of('FV/2026/12/000001'),
            CalendarDate::of('2026-12-01'),
            CalendarDate::of('2026-12-01'),
            $state,
            2,
        );

        $k3 = $this->correct($invoice, 3, 2, new CorrectionChanges(buyerName: 'Nabywca Polska S.A.'));

        self::assertSame(3, $k3->revision);
        self::assertSame('Nabywca Polska S.A.', $invoice->currentState()->buyer->name);
    }

    #[Test]
    public function correction_reason_is_optional_and_normalised(): void
    {
        $invoice = $this->issueInvoice($this->numbers, [$this->newLine('Towar', '10', '100.00')]);

        $withoutReason = $this->correct($invoice, 1, 0, new CorrectionChanges(buyerName: 'Nabywca 2'));
        $withReason = $invoice->correct(
            $this->documentId(2),
            1,
            CalendarDate::of('2026-12-02'),
            "  Zmiana   nazwy\tnabywcy ",
            new CorrectionChanges(buyerName: 'Nabywca 3'),
            $this->numbers,
        );

        self::assertNull($withoutReason->reason);
        self::assertSame('Zmiana nazwy nabywcy', $withReason->reason);
    }

    #[Test]
    public function correction_from_persistence_recomputes_differences_from_stored_states(): void
    {
        $before = $this->invoiceState($this->newLine('Towar', '10', '100.00'));
        $after = $this->invoiceState($this->newLine('Towar', '8', '100.00'));

        $correction = Correction::fromPersistence(
            $this->documentId(1),
            $this->accountId(),
            $this->documentId(100),
            1,
            DocumentNumber::of('KOR/2026/12/000001'),
            CalendarDate::of('2026-12-02'),
            null,
            $before,
            $after,
        );

        self::assertSame(CorrectionType::Decrease, $correction->type());
        self::assertSame('-246.00', $correction->outcome->difference->total->gross->toString());
    }

    private function correct(Invoice $invoice, int $correctionNumber, int $expectedRevision, CorrectionChanges $changes): Correction
    {
        return $invoice->correct(
            $this->documentId($correctionNumber),
            $expectedRevision,
            CalendarDate::of('2026-12-02'),
            null,
            $changes,
            $this->numbers,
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
