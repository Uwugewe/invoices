# Model danych (PostgreSQL)

> Opisuje tabele, ograniczenia, indeksy i sposób zapisu oraz uzasadnia decyzje. Wybór strategii wyszukiwania, indeksów i paginacji uzasadnia [architecture.md](architecture.md), sekcja 6.

## Przegląd

| Tabela | Co przechowuje | Przyrost przy docelowej skali |
|---|---|---|
| `documents` | faktury i korekty; każdy wiersz to jedna rewizja z pełnymi danymi stron i sumami | ok. 330 tys. dziennie |
| `document_lines` | pozycje każdej rewizji (wszystkie, nie tylko zmienione) | ok. 3,3 mln dziennie |
| `idempotency_keys` | klucze idempotencji żądań tworzących dokumenty | ok. 330 tys. dziennie |
| `document_number_sequences` | liczniki numeracji per konto, typ dokumentu i miesiąc | 2 wiersze na aktywne konto miesięcznie |

## Kluczowe decyzje

1. **Faktury i korekty w jednej tabeli.** Wyszukiwanie po obu typach dokumentów (punkt 5 zadania) to jedno zapytanie na jednej tabeli, bez `UNION`. Stan „przed” i „po” dowolnej korekty czyta się zawsze w ten sam sposób.
2. **`invoice_id` jest wypełnione zawsze.** Wskazuje fakturę, której dotyczy dokument, a w samej fakturze wskazuje na nią samą. Dzięki temu:
   - `UNIQUE (invoice_id, revision)` obejmuje cały łańcuch, łącznie z rewizją 0,
   - `WHERE invoice_id = X` zwraca wszystkie rewizje faktury X,
   - stan „przed” dowolnej korekty to `(invoice_id, revision - 1)`, bez wyjątków.
3. **Każda rewizja zapisuje pełny stan.** Stan w dowolnej rewizji to jeden wiersz `documents` z jego pozycjami, bez odtwarzania łańcucha.
4. **Różnice korekty liczone przy odczycie, z zapisanych kwot.** Różnica to zapisane kwoty rewizji `n` minus zapisane kwoty rewizji `n-1`. Kwot nigdy nie przelicza się przy odczycie z `ilość × cena`, więc późniejsza zmiana reguł zaokrąglania w kodzie nie zmieni wystawionych dokumentów. Repozytorium przy wczytywaniu sprawdza, czy kwoty wyliczone przez domenę zgadzają się z zapisanymi, i zgłasza błąd przy rozbieżności.
5. **Klucze idempotencji i liczniki w PostgreSQL, nie w Redisie.** Muszą zapisać się atomowo razem z dokumentem. Zapewnia to tylko ta sama transakcja w tej samej bazie. Przy dwóch systemach (baza i Redis) pojawia się problem podwójnego zapisu: awaria procesu między zapisami daje duplikaty albo dziury w numeracji.
6. **Identyfikatory UUIDv7 generowane w aplikacji (`Str::uuid7()`).** Faktura ustawia `invoice_id = id` w tym samym `INSERT`, więc id musi być znane przed zapisem. UUIDv7 rośnie w czasie, więc nowe wiersze trafiają na koniec indeksu, w przeciwieństwie do losowego UUIDv4. Identyfikatory w URL-ach nie są kolejnymi liczbami, które łatwo zgadnąć.
7. **`next_position` jest zapisywane.** Numerów usuniętych pozycji nie używa się ponownie, a po usunięciu pozycji o najwyższym numerze nie da się odtworzyć następnego wolnego numeru z bieżących pozycji.

## Tabele

### `documents`

| Kolumna | Typ | Null | Opis |
|---|---|---|---|
| `id` | `uuid` | nie | UUIDv7 z aplikacji |
| `account_id` | `uuid` | nie | konto sprzedawcy z nagłówka `X-Account-Id` (patrz „Konto sprzedawcy”) |
| `type` | `varchar(16)` | nie | `invoice` albo `correction` |
| `invoice_id` | `uuid` | nie | faktura, której dotyczy dokument; w fakturze równe `id` |
| `revision` | `integer` | nie | 0 dla faktury, 1..n dla kolejnych korekt |
| `number` | `varchar(64)` | nie | np. `FV/2026/12/000123`, `KOR/2026/12/000045` |
| `issue_date` | `date` | nie | data wystawienia dokumentu |
| `sale_date` | `date` | tak | data sprzedaży, tylko w fakturze |
| `currency` | `char(3)` | nie | kod ISO 4217, taki sam w całym łańcuchu |
| `reason` | `text` | tak | przyczyna korekty, opcjonalna; w fakturze zawsze `NULL` |
| `seller_name` | `varchar(255)` | nie | |
| `seller_nip` | `char(10)` | nie | same cyfry |
| `seller_street` | `varchar(255)` | nie | |
| `seller_postal_code` | `varchar(16)` | nie | |
| `seller_city` | `varchar(100)` | nie | |
| `seller_country` | `char(2)` | nie | kod ISO 3166-1 |
| `buyer_name` … `buyer_country` | jak `seller_*` | nie | dane nabywcy w tej rewizji |
| `total_net` | `numeric(18,2)` | nie | suma netto stanu w tej rewizji |
| `total_vat` | `numeric(18,2)` | nie | |
| `total_gross` | `numeric(18,2)` | nie | |
| `next_position` | `integer` | nie | następny wolny numer pozycji |
| `line_names` | `text` | nie | nazwy pozycji tej rewizji oddzielone znakiem nowej linii; kopia na potrzeby wyszukiwania, zapisywana razem z dokumentem |
| `created_at` | `timestamptz` | nie | domyślnie `now()` |

```sql
PRIMARY KEY (id)
FOREIGN KEY (invoice_id) REFERENCES documents (id)
UNIQUE (invoice_id, revision)
UNIQUE (account_id, type, number)

CHECK (type IN ('invoice', 'correction'))
CHECK (
    (type = 'invoice'    AND revision = 0 AND invoice_id = id  AND sale_date IS NOT NULL AND reason IS NULL)
    OR
    (type = 'correction' AND revision > 0 AND invoice_id <> id AND sale_date IS NULL)
)
CHECK (total_gross = total_net + total_vat)
CHECK (next_position > 0)
```

Indeksy wyszukiwania (rozszerzenia `pg_trgm` i `btree_gin`):

```sql
CREATE INDEX documents_search_order_idx ON documents (account_id, issue_date DESC, id DESC);
CREATE INDEX documents_search_text_idx ON documents
    USING gin (account_id, buyer_name gin_trgm_ops, line_names gin_trgm_ops);
```

PostgreSQL sprawdza klucz obcy po wstawieniu wiersza, więc faktura może wskazywać samą siebie w jednym `INSERT`.

Pojedynczy `CHECK` widzi tylko swój wiersz, dlatego kilku reguł nie wymusi baza. Pilnuje ich kod aplikacji i testy:
- `invoice_id` korekty wskazuje fakturę, a nie inną korektę,
- wszystkie rewizje łańcucha mają to samo konto, walutę i sprzedawcę.

### `document_lines`

| Kolumna | Typ | Null | Opis |
|---|---|---|---|
| `document_id` | `uuid` | nie | rewizja, do której należy pozycja |
| `position` | `integer` | nie | numer pozycji, stały w całym łańcuchu korekt |
| `name` | `varchar(512)` | nie | |
| `quantity` | `numeric(13,4)` | nie | |
| `unit_net_price` | `numeric(11,2)` | nie | |
| `vat_rate` | `varchar(2)` | nie | `23`, `8`, `5`, `0`, `zw`, `np` |
| `net` | `numeric(14,2)` | nie | wartość netto pozycji |
| `vat` | `numeric(14,2)` | nie | kwota VAT pozycji |
| `gross` | `numeric(14,2)` | nie | wartość brutto pozycji |

```sql
PRIMARY KEY (document_id, position)
FOREIGN KEY (document_id) REFERENCES documents (id)

CHECK (position > 0)
CHECK (quantity > 0)
CHECK (unit_net_price >= 0)
CHECK (vat_rate IN ('23', '8', '5', '0', 'zw', 'np'))
CHECK (gross = net + vat)
```

Każda rewizja zapisuje wszystkie swoje pozycje, także niezmienione. Korekta „do zera” to rewizja bez pozycji.

Precyzje kolumn wynikają z limitów w domenie:

| Wartość | Limit w domenie | Kolumna |
|---|---|---|
| Ilość | > 0, maks. 999 999 999,9999 | `numeric(13,4)` |
| Cena jednostkowa netto | ≥ 0, maks. 999 999 999,99 | `numeric(11,2)` |
| Kwoty pozycji | brutto maks. 999 999 999 999,99 | `numeric(14,2)` |
| Sumy dokumentu | maks. 1000 pozycji | `numeric(18,2)` |

### `idempotency_keys`

| Kolumna | Typ | Null | Opis |
|---|---|---|---|
| `account_id` | jak `documents.account_id` | nie | |
| `key` | `varchar(255)` | nie | wartość nagłówka `Idempotency-Key` |
| `request_hash` | `char(64)` | nie | SHA-256 z metody, ścieżki i treści żądania |
| `document_id` | `uuid` | tak | dokument utworzony przez żądanie; ustawiany przed `COMMIT` |
| `created_at` | `timestamptz` | nie | domyślnie `now()` |

```sql
PRIMARY KEY (account_id, key)
FOREIGN KEY (document_id) REFERENCES documents (id)
INDEX (created_at)   -- pod usuwanie starych kluczy (niewdrożone)
```

Przebieg w transakcji tworzącej dokument:

1. Na początku: `INSERT … ON CONFLICT (account_id, key) DO NOTHING RETURNING key`.
2. Jeśli ten sam klucz przetwarza właśnie inna transakcja, `INSERT` czeka na jej zakończenie.
   - **Tamta zatwierdziła zmiany:** nic nie zostało wstawione, więc odczytujemy istniejący wiersz. Jeśli `request_hash` jest ten sam, zwracamy 201 z zapisanym dokumentem. Dokumenty są niezmienne, więc odpowiedź jest identyczna jak za pierwszym razem. Jeśli hash jest inny, zwracamy 422, bo klucz użyto ponownie dla innego żądania.
   - **Tamta została wycofana:** nasz `INSERT` się udaje i przetwarzamy żądanie normalnie.
3. Przed `COMMIT`: `UPDATE idempotency_keys SET document_id = …`.

Klucze są potrzebne tylko do obsługi ponowień, więc wiersze starsze niż okno ponowień (np. 48 godzin) można usuwać. Czyszczenie nie jest wdrożone, bo wykracza poza zakres zadania. Indeks na `created_at` jest pod nie przygotowany.

### `document_number_sequences`

| Kolumna | Typ | Null | Opis |
|---|---|---|---|
| `account_id` | jak `documents.account_id` | nie | |
| `document_type` | `varchar(16)` | nie | `invoice` albo `correction` |
| `period` | `char(7)` | nie | `YYYY-MM` z daty wystawienia |
| `last_number` | `integer` | nie | ostatni nadany numer |

```sql
PRIMARY KEY (account_id, document_type, period)
```

Nadanie numeru w transakcji tworzącej dokument:

```sql
INSERT INTO document_number_sequences (account_id, document_type, period, last_number)
VALUES (:account_id, :type, :period, 1)
ON CONFLICT (account_id, document_type, period)
DO UPDATE SET last_number = document_number_sequences.last_number + 1
RETURNING last_number;
```

- Wiersz licznika jest zablokowany do końca transakcji, więc równoczesne dokumenty tego samego konta, typu i miesiąca dostają kolejne numery po kolei.
- Wycofanie transakcji cofa też licznik, więc w numeracji nie ma dziur.
- Różne konta nie blokują się nawzajem.
- Numer nadajemy na końcu transakcji, po walidacji i obliczeniach, tuż przed zapisem dokumentu, żeby blokada licznika trwała jak najkrócej.

**Dlaczego nie `COUNT` ani `MAX` z `documents`.** Odczyt i zapis to wtedy dwa osobne kroki. Między nimi inne żądanie może odczytać tę samą wartość i dostać ten sam numer. Liczenie z `documents` wymagałoby dodatkowej blokady doradczej (`pg_advisory_xact_lock`) na każdą serię. Tabela liczników łączy odczyt, podbicie i blokadę w jednym poleceniu i obsługuje pierwszy dokument w miesiącu. Pozwala też w przyszłości kontynuować numerację z poprzedniego systemu (ustawienie `last_number`) albo dodać ustawienia serii: prefiks, format, reset.

Format numeru: `FV/{rok}/{miesiąc}/{numer}` dla faktur, `KOR/{rok}/{miesiąc}/{numer}` dla korekt, np. `FV/2026/12/000123`.

## Typowe zapytania

Wszystkie poniższe zapytania korzystają z indeksu `UNIQUE (invoice_id, revision)`.

| Potrzeba | Zapytanie |
|---|---|
| Stan bieżący faktury X | `SELECT … FROM documents WHERE invoice_id = :x ORDER BY revision DESC LIMIT 1`, potem pozycje tej rewizji |
| Stan w rewizji N | `WHERE invoice_id = :x AND revision = :n` |
| Różnice korekty w rewizji n | korekta (rewizja `n`) i rewizja `n-1` (`invoice_id = :x AND revision = :n - 1`) z ich pozycjami, potem `CorrectionOutcome::between()` |
| Wyszukiwanie dokumentów konta | jedno zapytanie na `documents` z indeksami wyszukiwania, opis w [architecture.md](architecture.md), sekcja 6 |
| Pozycje rewizji | `SELECT … FROM document_lines WHERE document_id IN (…) ORDER BY document_id, position` (osobne zapytanie zamiast złączenia, żeby nie powtarzać kolumn dokumentu w każdym wierszu) |

Wystawienie korekty (jedna transakcja):
1. Rezerwacja klucza idempotencji. Ponowione żądanie kończy się w tym miejscu i dostaje zapisaną wcześniej korektę.
2. Blokada faktury: `SELECT … FROM documents WHERE id = :x AND account_id = :a AND type = 'invoice' FOR UPDATE`, z `SET LOCAL lock_timeout = '5s'`. Po przekroczeniu limitu klient dostaje 503 z `Retry-After`.
3. Odczyt stanu bieżącego.
4. Sprawdzenie `expected_revision` i obliczenie korekty w domenie.
5. Nadanie numeru.
6. Zapis rewizji `n+1` z pozycjami i powiązanie klucza idempotencji z korektą.

Blokady są zawsze brane w tej samej kolejności: klucz idempotencji, wiersz faktury, licznik numeracji. Dwie transakcje nie mogą więc czekać na siebie nawzajem w kółko (deadlock).

Gdyby w kodzie zabrakło blokady, `UNIQUE (invoice_id, revision)` i tak nie dopuści dwóch korekt o tym samym numerze rewizji.

## Skala

- **Partycjonowanie.** Przy 5 latach historii (ok. 600 mln dokumentów i 6 mld pozycji) `documents` i `document_lines` należy partycjonować zakresami czasu. UUIDv7 zawiera znacznik czasu, więc partycje mogą być zakresami `id` (i `document_id` w pozycjach), bez dodatkowej kolumny z datą w kluczu głównym. Opisane jako kierunek rozwoju, nie jest wdrożone.
- **Klucze idempotencji** rosną o ok. 330 tys. wierszy dziennie, więc w produkcji trzeba je usuwać po upływie okna ponowień: zwykłym `DELETE` po `created_at` albo, przy większym ruchu, partycjami dziennymi usuwanymi w całości. Nie jest wdrożone.
- **Liczniki** blokują jeden wiersz na konto, typ i miesiąc, więc przy milionach kont obciążenie rozkłada się na wiele wierszy.

## Konto sprzedawcy (uproszczenie)

Specyfikacja nie określa uwierzytelniania, więc konto identyfikuje nagłówek `X-Account-Id` z UUID konta. Brak nagłówka albo niepoprawny UUID kończy się odpowiedzią 400. Nie ma tabeli kont ani klucza obcego: `account_id` to UUID zapisywany w dokumentach, licznikach i kluczach idempotencji. Numeracja i wyszukiwanie są zawężane do konta z nagłówka.

W produkcji nagłówek zastąpiłoby uwierzytelnianie, np. token API, a konto ustalałby middleware. Domena i warstwa aplikacji dostają identyfikator konta niezależnie od tego, skąd pochodzi, więc taka zmiana dotyczy tylko warstwy HTTP.
