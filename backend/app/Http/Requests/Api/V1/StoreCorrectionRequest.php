<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Invoicing\Application\DTOs\IssueCorrectionInput;
use App\Invoicing\Domain\Correction\Entities\Correction;
use App\Invoicing\Domain\Correction\Interfaces\LineChange;
use App\Invoicing\Domain\Correction\ValueObjects\AddLine;
use App\Invoicing\Domain\Correction\ValueObjects\CorrectionChanges;
use App\Invoicing\Domain\Correction\ValueObjects\RemoveLine;
use App\Invoicing\Domain\Correction\ValueObjects\UpdateLine;
use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\LineItem;
use App\Invoicing\Domain\Document\ValueObjects\Quantity;
use App\Invoicing\Domain\Document\ValueObjects\UnitNetPrice;
use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Invoice\Exceptions\InvoiceNotFound;
use App\Invoicing\Domain\Shared\Text;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/invoices/{invoice_id}/corrections. Rules check the shape of the JSON; business
 * rules (e.g. the line exists, the correction changes something) are checked by the domain.
 *
 * `lines` is a list of operations on the current state of the invoice:
 * - {"action": "add", "name", "quantity", "unit_net_price", "vat_rate"}: new line, all fields required,
 * - {"action": "update", "position", ...}: only the given fields change,
 * - {"action": "remove", "position"}.
 */
final class StoreCorrectionRequest extends ApiRequest
{
    private const array ACTIONS = ['add', 'update', 'remove'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer'],
            'issue_date' => ['required', 'string'],
            'reason' => ['nullable', 'string'],
            'buyer' => ['sometimes', 'array'],
            'buyer.name' => ['sometimes', 'string'],
            // Only the buyer's name and address can be corrected. A NIP is rejected, not silently ignored.
            'buyer.nip' => ['prohibited'],
            ...self::addressRules('buyer.address', required: false),
            'lines' => ['sometimes', 'array', 'list'],
            'lines.*' => ['required', 'array'],
            'lines.*.action' => ['required', 'string', Rule::in(self::ACTIONS)],
            'lines.*.position' => ['required_unless:lines.*.action,add', 'integer'],
            'lines.*.name' => ['required_if:lines.*.action,add', 'string'],
            'lines.*.quantity' => ['required_if:lines.*.action,add', 'string'],
            'lines.*.unit_net_price' => ['required_if:lines.*.action,add', 'string'],
            'lines.*.vat_rate' => ['required_if:lines.*.action,add', 'string', Rule::enum(VatRate::class)],
        ];
    }

    public function toInput(): IssueCorrectionInput
    {
        $values = new DomainValues;

        $issueDate = $values->attempt('issue_date', fn () => CalendarDate::of((string) $this->input('issue_date')));
        $reason = $this->input('reason') === null
            ? null
            : $values->attempt('reason', fn () => Text::required((string) $this->input('reason'), 'reason', Correction::REASON_MAX_LENGTH));
        $buyerName = $this->has('buyer.name') ? $this->name($values, 'buyer.name') : null;
        $buyerAddress = $this->has('buyer.address') ? $this->address($values, 'buyer.address') : null;
        $lineChanges = $this->lineChanges($values);

        $values->throwIfInvalid();

        return new IssueCorrectionInput(
            $this->accountId(),
            $this->idempotencyKey(),
            $this->requestHash(),
            $this->invoiceId(),
            (int) $this->input('expected_revision'),
            $issueDate,
            $reason,
            new CorrectionChanges($buyerName, $buyerAddress, $lineChanges),
        );
    }

    /**
     * Invoice id from the URL. A value that is not a valid document id cannot belong to any
     * invoice, so it is reported the same way as a missing invoice (404).
     */
    public function invoiceId(): DocumentId
    {
        $id = (string) $this->route('invoice_id');

        try {
            return DocumentId::of($id);
        } catch (InvariantViolation) {
            throw InvoiceNotFound::withId($id);
        }
    }

    /**
     * @return list<LineChange>
     */
    private function lineChanges(DomainValues $values): array
    {
        $changes = [];

        foreach ((array) $this->input('lines', []) as $i => $line) {
            $change = match ($line['action']) {
                'add' => $this->addLine($values, "lines.{$i}", $line),
                'update' => $this->updateLine($values, "lines.{$i}", $line),
                'remove' => new RemoveLine((int) $line['position']),
            };

            if ($change !== null) {
                $changes[] = $change;
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function addLine(DomainValues $values, string $path, array $line): ?AddLine
    {
        $newLine = $this->newLine($values, $path, $line);

        return $newLine === null ? null : new AddLine($newLine);
    }

    /**
     * Fields left out of the request stay as they are. A field that fails is reported under
     * its path and the whole request is rejected by throwIfInvalid().
     *
     * @param  array<string, mixed>  $line
     */
    private function updateLine(DomainValues $values, string $path, array $line): UpdateLine
    {
        return new UpdateLine(
            (int) $line['position'],
            isset($line['name'])
                ? $values->attempt("{$path}.name", fn () => Text::required((string) $line['name'], 'name', LineItem::NAME_MAX_LENGTH))
                : null,
            isset($line['quantity'])
                ? $values->attempt("{$path}.quantity", fn () => Quantity::of((string) $line['quantity']))
                : null,
            isset($line['unit_net_price'])
                ? $values->attempt("{$path}.unit_net_price", fn () => UnitNetPrice::of((string) $line['unit_net_price']))
                : null,
            isset($line['vat_rate']) ? VatRate::from((string) $line['vat_rate']) : null,
        );
    }
}
