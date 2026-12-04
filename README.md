# Faktury sprzedażowe i korekty

Moduł faktur sprzedażowych i korygujących: REST API w Laravelu na PostgreSQL, uruchamiany w Docker Compose.

Projekt przygotowałem jako zadanie rekrutacyjne. Szczegóły projektu, decyzje projektowe i ich uzasadnienie mogę omówić na rozmowie.

Dokumentacja:
- [docs/architecture.md](docs/architecture.md): architektura, obliczenia kwot, korekty, współbieżność i wyszukiwanie,
- [docs/schema.md](docs/schema.md): schemat bazy, indeksy, blokady i skala.

## Endpointy

Każde żądanie wymaga nagłówka `X-Account-Id` (UUID konta sprzedawcy). Żądania, które tworzą dokumenty, wymagają też `Idempotency-Key`.

| Metoda | Ścieżka | Opis |
|---|---|---|
| `POST` | `/api/v1/invoices` | wystawienie faktury |
| `POST` | `/api/v1/invoices/{invoice_id}/corrections` | korekta faktury |
| `GET` | `/api/v1/documents` | wyszukiwanie faktur i korekt |
| `GET` | `/api/v1/documents/{document_id}` | faktura albo korekta w stanie swojej rewizji |

Błędy:
- **400**: brak nagłówka albo zła wartość,
- **404**: dokument nie istnieje albo należy do innego konta,
- **409** `revision_conflict`: korekta wysłana na nieaktualnej rewizji, trzeba odświeżyć fakturę,
- **422**: błędne dane albo `Idempotency-Key` użyty wcześniej dla innego żądania,
- **503** `lock_timeout`: fakturę zmienia inne żądanie, można ponowić to samo żądanie z tym samym kluczem.

## Stos

PHP 8.4, Laravel 13, PostgreSQL 18, nginx. Wszystko działa w Docker Compose, więc na hoście nie trzeba instalować PHP.

## Uruchomienie

```bash
printf 'UID=%s\nGID=%s\n' "$(id -u)" "$(id -g)" > .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app cp -n .env.example .env
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
```

Pierwsza linia zapisuje twój UID i GID do `.env` w katalogu głównym. Kontener PHP działa wtedy jako twój użytkownik, więc może pisać w katalogu `backend/`, a pliki tworzone przez composer i artisan należą do ciebie. Bez tego kontener działa z UID 1000 i przy innym UID na hoście kończy się błędem `Permission denied`.

API: http://localhost:8080. Porty można zmienić zmiennymi `APP_PORT` i `DB_FORWARD_PORT` (także w tym samym `.env`).

Baza z hosta (np. DBeaver): `localhost:54320`, baza `invoices`, użytkownik `invoices`, hasło `secret`.

## Przykład: wystawienie faktury

Kwoty i ilości przesyła się jako stringi. Konto sprzedawcy identyfikuje nagłówek `X-Account-Id` (UUID), a nagłówek `Idempotency-Key` chroni przed duplikatem przy ponowieniu żądania.

```bash
curl -s http://localhost:8080/api/v1/invoices \
  -H 'Content-Type: application/json' \
  -H 'X-Account-Id: 0193a0b0-0000-7000-8000-000000000001' \
  -H 'Idempotency-Key: 6f1c2d3e-example-1' \
  -d '{
    "issue_date": "2026-12-01",
    "sale_date": "2026-12-01",
    "currency": "PLN",
    "seller": {"name": "Sprzedawca Sp. z o.o.", "nip": "1234563218",
      "address": {"street": "ul. Prosta 1", "postal_code": "00-001", "city": "Warszawa", "country_code": "PL"}},
    "buyer": {"name": "Nabywca S.A.", "nip": "9876543210",
      "address": {"street": "ul. Krzywa 2", "postal_code": "30-002", "city": "Kraków", "country_code": "PL"}},
    "lines": [{"name": "Towar", "quantity": "10", "unit_net_price": "100.00", "vat_rate": "23"}]
  }'
```

## Przykład: korekta faktury

`{invoice_id}` to `data.id` z odpowiedzi na wystawienie faktury. `expected_revision` to rewizja, którą klient widział: 0 dla faktury bez korekt, a później `data.revision` ostatniej korekty. Jeśli w międzyczasie ktoś wystawił inną korektę, API zwraca 409.

```bash
curl -s http://localhost:8080/api/v1/invoices/{invoice_id}/corrections \
  -H 'Content-Type: application/json' \
  -H 'X-Account-Id: 0193a0b0-0000-7000-8000-000000000001' \
  -H 'Idempotency-Key: 6f1c2d3e-example-2' \
  -d '{
    "expected_revision": 0,
    "issue_date": "2026-12-05",
    "reason": "Zwrot 2 szt.",
    "lines": [{"action": "update", "position": 1, "quantity": "8"}]
  }'
```

Operacje na pozycjach: `{"action": "add", "name", "quantity", "unit_net_price", "vat_rate"}`, `{"action": "update", "position", ...tylko zmieniane pola}` i `{"action": "remove", "position"}`. Zmiana danych nabywcy: `"buyer": {"name": "…"}` albo `"buyer": {"address": {…pełny adres…}}`.

## Przykład: wyszukiwanie dokumentów

Wszystkie filtry są opcjonalne: `contractor_name` (fragment nazwy nabywcy), `line_name` (fragment nazwy pozycji), `issue_date_from`, `issue_date_to`, `type` (`invoice` albo `correction`), a do tego `limit` (domyślnie 20, najwyżej 100). Kolejną stronę pobiera się, przekazując `cursor` z `meta.next_cursor` poprzedniej odpowiedzi.

```bash
curl -s -G http://localhost:8080/api/v1/documents \
  -H 'X-Account-Id: 0193a0b0-0000-7000-8000-000000000001' \
  --data-urlencode 'contractor_name=nabywca' \
  --data-urlencode 'issue_date_from=2026-12-01' \
  --data-urlencode 'limit=20'
```

## Przykład: podgląd dokumentu

Faktura albo korekta w stanie swojej rewizji, a dla korekty także różnice względem poprzedniej rewizji.

```bash
curl -s http://localhost:8080/api/v1/documents/{document_id} \
  -H 'X-Account-Id: 0193a0b0-0000-7000-8000-000000000001'
```

## Testy

```bash
# jednorazowo: baza dla testów z bazą danych
docker compose exec db createdb -U invoices invoices_test

docker compose exec app php artisan test --testsuite=Unit      # domena, bez bazy
docker compose exec app php artisan test --testsuite=Feature   # API na bazie invoices_test
```

Testy z bazą używają `RefreshDatabase`, więc same tworzą schemat w `invoices_test`.

## Symulacja współbieżności

Testy z `RefreshDatabase` wykonują cały test w jednej transakcji, więc nie pokażą prawdziwego wyścigu. Do tego służy komenda, która wysyła wiele żądań naraz do działającego API (nginx → php-fpm → PostgreSQL):

```bash
docker compose exec app php artisan invoices:simulate-concurrency            # domyślnie 10 żądań naraz
docker compose exec app php artisan invoices:simulate-concurrency --requests=20
```

Sprawdza trzy scenariusze, każdy na nowym koncie:
1. N faktur naraz z różnymi kluczami: wszystkie 201, numery 1…N bez luk i duplikatów.
2. N razy to samo żądanie z tym samym `Idempotency-Key`: wszystkie 201 z tym samym dokumentem, na koncie jest jeden dokument.
3. N korekt tej samej faktury naraz z `expected_revision: 0`: jedna 201, pozostałe 409 `revision_conflict`. Kolejna korekta dostaje numer 2, czyli odrzucone nie zużyły numerów.

Komenda pracuje na bazie aplikacji (`invoices`) i zostawia w niej utworzone dokumenty. php-fpm ma domyślnie 5 workerów, więc tyle żądań wykonuje się naprawdę równocześnie, a reszta czeka w kolejce. To wystarcza do wywołania wyścigu.
