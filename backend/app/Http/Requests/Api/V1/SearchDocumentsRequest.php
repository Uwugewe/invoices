<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Invoicing\Application\DTOs\DocumentCursor;
use App\Invoicing\Application\DTOs\DocumentFilters;
use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\LineItem;
use App\Invoicing\Domain\Document\ValueObjects\Party;
use App\Invoicing\Domain\Shared\Text;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/documents?contractor_name=&line_name=&issue_date_from=&issue_date_to=&type=&cursor=&limit=
 *
 * Every filter is optional. Values are parsed once, after the shape rules pass, so errors of all
 * parameters are reported together under their names.
 */
final class SearchDocumentsRequest extends ApiRequest
{
    private const int DEFAULT_LIMIT = 20;

    private const int MAX_LIMIT = 100;

    private DocumentFilters $filters;

    private ?DocumentCursor $cursor = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'contractor_name' => ['nullable', 'string'],
            'line_name' => ['nullable', 'string'],
            'issue_date_from' => ['nullable', 'string'],
            'issue_date_to' => ['nullable', 'string'],
            'type' => ['nullable', 'string', Rule::enum(DocumentType::class)],
            'cursor' => ['nullable', 'string'],
            'limit' => ['nullable', 'integer', 'between:1,'.self::MAX_LIMIT],
        ];
    }

    public function filters(): DocumentFilters
    {
        return $this->filters;
    }

    /**
     * The `next_cursor` of the previous page; null for the first page.
     */
    public function cursor(): ?DocumentCursor
    {
        return $this->cursor;
    }

    public function limit(): int
    {
        return (int) ($this->input('limit') ?? self::DEFAULT_LIMIT);
    }

    protected function passedValidation(): void
    {
        $values = new DomainValues;

        $contractorName = $this->fragment($values, 'contractor_name', Party::NAME_MAX_LENGTH);
        $lineName = $this->fragment($values, 'line_name', LineItem::NAME_MAX_LENGTH);
        $issuedFrom = $this->calendarDate($values, 'issue_date_from');
        $issuedTo = $this->calendarDate($values, 'issue_date_to');
        $type = $this->input('type') === null ? null : DocumentType::from((string) $this->input('type'));
        $this->cursor = $this->input('cursor') === null
            ? null
            : $values->attempt('cursor', fn () => DocumentCursor::fromString((string) $this->input('cursor')));

        $values->throwIfInvalid();

        $this->filters = new DocumentFilters($contractorName, $issuedFrom, $issuedTo, $lineName, $type);
    }

    /**
     * Names are stored with whitespace normalised (Text::required), so the fragment is normalised
     * the same way: "Nabywca   S.A." finds "Nabywca S.A.".
     */
    private function fragment(DomainValues $values, string $name, int $maxLength): ?string
    {
        $value = $this->input($name);

        return $value === null ? null : $values->attempt($name, fn () => Text::required((string) $value, $name, $maxLength));
    }

    private function calendarDate(DomainValues $values, string $name): ?CalendarDate
    {
        $value = $this->input($name);

        return $value === null ? null : $values->attempt($name, fn () => CalendarDate::of((string) $value));
    }
}
