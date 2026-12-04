# Dokumentacja techniczna

## 1. Architektura

W związku z charakterem projektu postanowiłem napisać go w DDD, w którym bounded contextem jest `Invoicing`, value objecty dbają o poprawność danych. Domena posiada niezmienniki: poprawność kwot, niezmienność wystawionych dokumentów, łańcuch korekt budowanych na stanie po poprzednich, odtwarzanie stanu historycznego. Trzymanie ich w czystych obiektach pozwala na łatwe testowanie.
Projekt powstał z uwzględnieniem zasad SOLID. Kod jest podzielony na warstwy:

```
  Domain/           czysty PHP, reguły, obliczenia, niezmienniki
    Document/       treść dokumentu wspólna dla faktury i korekty
      ValueObjects/   Amount, NetVatGross, Quantity, UnitNetPrice, Nip, Address, Party, LineItem, DocumentState,
                      DocumentId, AccountId, DocumentNumber, CalendarDate…
      Enums/          VatRate, DocumentType
      Interfaces/     DocumentNumbers
    Invoice/        agregat faktury
      Entities/       Invoice (Entity agregatu)
      Interfaces/     InvoiceRepository
      Exceptions/     RevisionConflict (409), InvoiceNotFound (404)
    Correction/     korekta: dokument, zmiany, kalkulator, różnice, typ
      Entities/       Correction
      ValueObjects/   CorrectionChanges, AddLine, UpdateLine, RemoveLine, CorrectionOutcome, LineDifference
      Enums/          CorrectionType, LineChangeKind
      Services/       CorrectionCalculator
      Interfaces/     LineChange
    Shared/         klasy pomocnicze
  Application/      przypadki użycia, DTO, wyjątki
    UseCases/         IssueInvoice, IssueCorrection
    Interfaces/       IdempotencyKeys, DocumentReader
    DTOs/             IssueInvoiceInput, IssueCorrectionInput (przetwarzanie http json na dane wejściowe),
                      DocumentView (dokument w odpowiedzi API),
                      DocumentFilters, DocumentCursor, DocumentSummary, DocumentPage (wyszukiwanie)
    Exceptions/       IdempotencyKeyReused (422), DocumentNotFound (404)
  Infrastructure/   PostgreSQL
    Database/         PostgresInvoiceRepository, PostgresDocumentNumbers, PostgresIdempotencyKeys,
                      PostgresDocumentReader, DocumentRows

backend/app/Console/ invoices:simulate-concurrency: symulacja sytuacji opisanej w specyfikacji (współbieżność)
```

**Oddzielenie HTTP od domeny.** FormRequest rozszerzyłem o metodę `toInput()`, która zamienia JSON na obiekt wejściowy przypadku użycia (`IssueInvoiceInput`, `IssueCorrectionInput`) zbudowany z value objectów. Dzięki temu logika HTTP zostaje w warstwie HTTP, a do przypadku użycia i domeny trafiają już dane znormalizowane dla domeny.

**Zapis i odczyt rozdzielone (CQRS).** Zmiana idzie ścieżką: przypadek użycia -> repozytorium -> agregat. Repozytorium zwraca agregat ponieważ tylko on pilnuje reguł zmiany i wczytuje go z blokadą. Odczyt idzie ścieżką: `DocumentReader` -> `DocumentView` -> JsonResponse, bez agregatu i bez blokad poniewaz przy wyświetlaniu nie ma reguł do pilnowania. Odczyt pokazuje też dane, których agregat nie ma - dowolną zapisaną rewizję, a później listy z wyszukiwarki.

**Odpowiedź budowana z zapisanych danych.** Po zapisie kontroler odczytuje dokument z bazy (`DocumentReader`). Dzięki temu ponowione żądanie z tym samym `Idempotency-Key` zwraca dokładnie tę samą odpowiedź co pierwsze, nawet jeśli w międzyczasie wystawiono korekty.

## 2. Model dokumentu

- **`DocumentState`** to treść faktury w danej rewizji: sprzedawca, nabywca, waluta i pozycje. Rewizja 0 to faktura pierwotna, a każda korekta tworzy kolejną rewizję.
- **Pozycja (`LineItem`)** ma numer `position`, który jest **stabilnym identyfikatorem w całym łańcuchu korekt**. Korekty odwołują się do pozycji po tym numerze. Pozycja dodana korektą dostaje kolejny wolny numer. Numerów usuniętych pozycji nie używa się ponownie, więc historia jest jednoznaczna.
- **Dane stron** (`Party`: nazwa, NIP, adres) są zapisywane na dokumencie jako snapshot, a nie referencja do kartoteki kontrahentów. Wystawiony dokument nie zmienia się, gdy zmienią się dane w kartotece.
- Wszystkie obiekty domeny są niemutowalne (`final readonly`). Każda operacja zwraca nowy obiekt.

## 3. Obliczenia kwot

| Element | Reprezentacja / reguła |
|---|---|
| Kwoty, ilości, ceny | Stringi dziesiętne -> `Brick\Math\BigDecimal`. **Nigdy float**, także w API: liczby przyjmujemy i zwracamy jako stringi. |
| Ilość | > 0, maks. 4 miejsca po przecinku (np. `1.5`, `0.25`) |
| Cena jednostkowa netto | ≥ 0 (0 dla gratisów) maks. 2 miejsca po przecinku |
| Netto pozycji | `round(ilość × cena, 2)` |
| VAT pozycji | `round(netto × stawka / 100, 2)` |
| Brutto pozycji | `netto + VAT` zawsze wyliczane |
| Sumy dokumentu | Suma zaokrąglonych wartości pozycji z rozbiciem per stawka VAT |
| Stawki | `23`, `8`, `5`, `0`, `zw`, `np`. `zw` i `np` mają 0% podatku, ale są osobnymi pozycjami rozbicia |

**Liczenie per pozycja** Liczenie VAT raz od sumy netto w danej stawce może dać wynik różny o kilka groszy, bo każda metoda zaokrągla na innym etapie. Wybrałem metodę per pozycja, bo dzięki niej dokument zawsze sumuje się wiersz po wierszu, a różnice w korekcie da się jednoznacznie przypisać do konkretnych pozycji. Przypadek graniczny pokrywa test `document_totals_are_the_sum_of_rounded_lines`.

**Limity.** Brutto pozycji nie przekracza 999 999 999 999,99, a dokument ma najwyżej 1000 pozycji. Dzięki temu sumy dokumentu mieszczą się w `NUMERIC(18,2)`.

## 4. Korekty

- **Wejście korekty to zmiany względem bieżącego stanu**, czyli stanu po wszystkich wcześniejszych korektach:
  - zmiana nazwy lub adresu nabywcy (NIP nabywcy i dane sprzedawcy są niezmienne),
  - `UpdateLine(position, …)`: częściowa zmiana pozycji (nazwa, ilość, cena, stawka). Pola pominięte pozostają bez zmian,
  - `AddLine(…)`: nowa pozycja,
  - `RemoveLine(position)`: usunięcie pozycji
- **`CorrectionCalculator`** (usługa domenowa) wylicza stan "po", różnice per pozycja i różnice sum (`po - przed`) w podziale na stawki.
- **Snapshot stanu po każdej korekcie.** Każda korekta przechowuje pełny stan "po". Dzięki temu:
  - jesteśmy w stanie odczytać stan historyczny w dowolnym punkcie łańcucha,
  - kolejna korekta zawsze startuje od snapshotu ostatniej korekty,
  - koszt to około 30 tys. korekt × 10 pozycji dziennie, co dla PostgreSQL jest pomijalne.
- **Typ korekty** wynika z wyliczeń, klient go nie podaje:

| Typ | Warunek |
|---|---|
| `increase` | brutto dokumentu rośnie |
| `decrease` | brutto dokumentu maleje |
| `neutral` | kwoty pozycji się zmieniają, ale brutto nie |
| `non_financial` | żadna kwota się nie zmienia (tylko dane nabywcy lub nazwy pozycji) |

- **Reguły:**
  - korekta bez zmian jest odrzucana
  - jedna pozycja może być zmieniona max 1 raz na korekte,
  - dozwolona jest korekta usuwajaca wszystkie pozycje.

**Korekta w API** (`POST /api/v1/invoices/{invoice_id}/corrections`):
- żądanie: `expected_revision` (wymagane), `issue_date`, opcjonalnie `reason`, opcjonalnie `buyer` z `name` i/lub pełnym `address` (`buyer.nip` jest odrzucany, bo korekta zmienia tylko nazwę i adres nabywcy), opcjonalnie `lines`, czyli lista operacji `{"action": "add" | "update" | "remove", ...}`. `update` i `remove` wskazują pozycję przez `position`. W `update` podaje się tylko zmieniane pola,
- odpowiedź (201): pełny stan dokumentu po korekcie, tak jak przy fakturze, a do tego `invoice` (id i numer faktury korygowanej), `correction_type`, `reason` i `differences`:
  - zmienione pozycje: przed, po i różnica,
  - różnica sum w podziale na stawki,
  - dane nabywcy przed i po, jeśli się zmieniły.

  Odpowiedź korekty pokazuje więc zarówno różnice, jak i stan historyczny w swojej rewizji,
- faktura spoza konta, nieistniejące albo niepoprawne `invoice_id` oraz id korekty zamiast faktury dają 404.

**Podgląd dokumentu** (`GET /api/v1/documents/{document_id}`): faktura albo korekta w tym samym kształcie co odpowiedź `POST`. Każdy dokument pokazuje stan swojej rewizji, więc późniejsze korekty nie zmieniają tego, co zwraca wcześniejszy dokument. Tak odtwarza się stan historyczny: faktura to rewizja 0, a każda korekta to kolejna rewizja. Dokument innego konta albo niepoprawne id dają 404 (`document_not_found`).

## 5. Agregat, numeracja i współbieżność

Model danych i mechanizmy zapisu (numeracja, klucze idempotencji, blokady, rewizje) opisuje [schema.md](schema.md).

**Agregat `Invoice`** jest korzeniem łańcucha korekt. Trzyma tylko to, czego potrzebują jego reguły: nagłówek faktury, stan bieżący i numer rewizji. Repozytorium wczytuje go z blokadą wiersza faktury (`SELECT … FOR UPDATE`), więc równoczesne korekty tej samej faktury wykonują się po kolei. Metoda `correct()`:

1. porównuje `expected_revision` z bieżącą rewizją; przy niezgodności rzuca `RevisionConflict`, czyli HTTP 409,
2. sprawdza, że data korekty nie jest wcześniejsza niż data faktury,
3. liczy korektę (`CorrectionCalculator`),
4. dopiero na końcu pobiera numer (`DocumentNumbers`), więc odrzucona korekta nie zużywa numeru, a blokada licznika trwa krótko,
5. przesuwa stan bieżący i rewizję, a potem zwraca nową encję `Correction`.

**Dlaczego `expected_revision` jest wymagane.** Blokada sprawia, że druga z dwóch równoczesnych korekt czeka, ale jej nie odrzuca. Bez `expected_revision` druga korekta zostałaby nałożona na stan, którego klient nie widział. Z nim klient dostaje 409 i odświeża fakturę. Korekty nie odrzucamy tylko dlatego, że wiersz jest chwilowo zablokowany (`NOWAIT`), bo czekanie trwa milisekundy. Górną granicę czekania wyznacza `lock_timeout`.

**Błędy w HTTP:**
- `InvariantViolation` -> 422,
- `RevisionConflict` -> 409,
- `InvoiceNotFound` i `DocumentNotFound` -> 404, także dla dokumentu innego konta, żeby nie ujawniać jego istnienia,
- przekroczenie `lock_timeout` (PostgreSQL `55P03`) -> 503 z nagłówkiem `Retry-After`.

**Dlaczego 503, a nie 409, przy przekroczeniu `lock_timeout`.** Taki błąd znaczy "chwilowo nie mogę", a nie "twoje dane są nieaktualne". Klient może ponowić to samo żądanie z tym samym `Idempotency-Key`. Transakcja została wycofana razem z rezerwacją klucza, więc ponowienie jest nową próbą. Kończy się 201 albo 409, jeśli w międzyczasie ktoś wystawił korektę. Kod 409 zostaje zarezerwowany dla `revision_conflict`, czyli sytuacji, w której klient musi odświeżyć fakturę. Dzięki temu logika klienta jest prosta: 409 oznacza "odśwież", a 503 "ponów". Mapowanie jest w jednym miejscu (`bootstrap/app.php`), bo to błąd bazy, a nie domeny. Może go zgłosić każda blokada w transakcji korekty, czyli wiersz faktury albo licznik numeracji.

**Jak to sprawdzić.** Testy Feature z `RefreshDatabase` wykonują test w jednej transakcji na jednym połączeniu, więc żądania nigdy nie biegną równocześnie. Prawdziwy wyścig pokazuje komenda `php artisan invoices:simulate-concurrency`. Wysyła N żądań naraz przez nginx i sprawdza numerację bez luk, jeden dokument przy ponowieniach z tym samym kluczem oraz jedną zwycięską korektę i 409 dla pozostałych (opis w README).

## 6. Wyszukiwanie

`GET /api/v1/documents` z parametrami `contractor_name`, `issue_date_from`, `issue_date_to`, `line_name`, `type`, `cursor` i `limit` (domyślnie 20, najwyżej 100). Wszystkie filtry są opcjonalne i można je łączyć dowolnie (warunek AND). Odpowiedź ma `data` ze skrótami dokumentów i `meta.next_cursor`. Skrót to nagłówek, nabywca i sumy, bez pozycji i bez typu korekty, bo do ustalenia typu trzeba porównać pozycje z poprzednią rewizją. Pełny dokument z różnicami zwraca `GET /api/v1/documents/{document_id}`.

**Co jest przeszukiwane.**
- Kontrahent to nabywca, bo sprzedawcą jest zawsze właściciel konta.
- Każdy dokument jest dopasowywany po własnych danych. Jeśli korekta zmieniła nazwę nabywcy, stara nazwa znajduje fakturę i korekty sprzed zmiany, a nowa nazwa korekty po niej. Korekta zapisuje pełny stan, więc fraza "Towar" znajduje fakturę i każdą korektę, która tę pozycję nadal zawiera.
- Wyniki są zawężone do konta z nagłówka `X-Account-Id`.

**Model danych: jedna tabela i żadnego złączenia, które mnoży wiersze.** Faktury i korekty są w `documents`, więc oba typy przeszukuje jedno zapytanie, bez `UNION`. Nazwy pozycji są dodatkowo zapisane w kolumnie `documents.line_names` w chwili wystawienia dokumentu. Taka kopia zwykle grozi rozjechaniem się danych, ale dokumenty się nie zmieniają, więc nie ma czego synchronizować. Dzięki temu każdy filtr jest warunkiem na wierszu dokumentu i zapytanie nie może zwrócić dokumentu dwa razy. Przy złączeniu z `document_lines` dokument z dwiema pasującymi pozycjami pojawiłby się dwukrotnie, a do tego tabela pozycji nie ma `account_id`, więc indeks na nazwach pozycji obejmowałby wszystkie konta. Jedyne złączenie, z wierszem faktury po numer faktury korygowanej, idzie po kluczu głównym i zawsze daje jeden wiersz.

**Wyszukiwanie tekstu: `ILIKE '%fragment%'` z indeksem trigramowym (`pg_trgm`).**
- Specyfikacja wymaga dopasowania fragmentów nazw bez względu na wielkość liter. Wyszukiwanie pełnotekstowe (`tsvector`) dopasowuje słowa i ich formy, a nie dowolny fragment ("owar" nie znajdzie "Towar"), więc tu nie pasuje.
- Zwykły indeks B-tree nie obsługuje wzorca zaczynającego się od `%`. Indeks trigramowy dzieli tekst na trójki znaków i obsługuje `LIKE` oraz `ILIKE` z `%` po obu stronach.
- Znaki `%`, `_` i `\` wpisane przez użytkownika są dopasowywane dosłownie. Fragment jest normalizowany tak samo jak zapisane nazwy (wielokrotne spacje zamienia się na jedną).
- Zewnętrznego silnika (Elasticsearch, OpenSearch) nie użyłem. Wymaga dodatkowej infrastruktury i synchronizacji z bazą, a nowy dokument nie byłby od razu widoczny w wynikach. Przy wyszukiwaniu zawężonym do konta wystarcza PostgreSQL. Zewnętrzny silnik to kierunek rozwoju, gdyby doszło wyszukiwanie odporne na literówki albo ranking trafności.

**Indeksy.**

| Indeks | Do czego służy |
|---|---|
| B-tree `(account_id, issue_date DESC, id DESC)` | konto, zakres dat, sortowanie i paginacja kursorem. Zapytanie bez filtrów tekstowych czyta kolejne wpisy indeksu od miejsca kursora i kończy po `limit + 1` wierszach. |
| GIN `(account_id, buyer_name gin_trgm_ops, line_names gin_trgm_ops)` | fragmenty nazwy kontrahenta i nazw pozycji w obrębie konta |

- Rozszerzenie `btree_gin` pozwala dodać `account_id` do indeksu GIN. Bez niego indeks trigramowy byłby wspólny dla wszystkich kont, a popularny fragment ("sp. z o.o.") trafiałby w dokumenty milionów kont, które potem trzeba odfiltrować.
- Jeden wielokolumnowy indeks GIN obsługuje dowolny podzbiór warunków (sam kontrahent, sama pozycja, oba), bo w GIN, inaczej niż w B-tree, kolejność kolumn nie ma znaczenia.
- Fragment krótszy niż 3 znaki nie daje trigramów. PostgreSQL (od wersji 13) nie skanuje wtedy całego indeksu: korzysta z części `account_id`, a warunek tekstowy sprawdza na znalezionych wierszach. Dlatego nie trzeba wymagać minimalnej długości frazy.
- Typ dokumentu nie ma osobnego indeksu. Ma tylko dwie wartości, więc jest sprawdzany na wierszach wskazanych przez powyższe indeksy.
- Który indeks użyć, decyduje planer PostgreSQL na podstawie statystyk. Dla małego konta albo wąskiego zakresu dat tańszy jest B-tree, dla rzadkiej frazy w dużym koncie GIN.

**Sortowanie: `issue_date DESC, id DESC`.** Najnowsze dokumenty są pierwsze. `id` jest unikalne, więc kolejność jest jednoznaczna także dla dokumentów z tą samą datą wystawienia.

**Paginacja: kursor (keyset) zamiast `OFFSET`.**
- `next_cursor` koduje datę i id ostatniego dokumentu na stronie. Kolejna strona to `WHERE (issue_date, id) < (:data, :id)` z tym samym sortowaniem.
- Dokument wystawiony w trakcie przeglądania nie przesuwa kolejnych stron, więc żaden dokument nie pojawi się dwa razy ani nie zostanie pominięty. Przy `OFFSET` nowy dokument przesuwa wszystkie strony o jedną pozycję i ostatni dokument strony 1 wraca na stronie 2. Pokazuje to test `pages_never_repeat_a_document_even_when_documents_are_added`.
- Każda strona kosztuje tyle samo, bo baza zaczyna od miejsca kursora w indeksie. `OFFSET 100000` musi najpierw przeczytać i odrzucić 100 tys. wierszy.
- Cena tego rozwiązania: nie ma numerów stron ani łącznej liczby wyników. `COUNT(*)` dla dużego konta oznacza przeczytanie wszystkich pasujących wierszy przy każdym wyszukiwaniu.
- Kursor jest nieprzezroczystym stringiem (base64url), więc jego format można zmienić bez zmiany API.

**Skala.** Przeciętne konto ma niewiele dokumentów (ok. 330 tys. dziennie na 5 mln kont), ale obciążenie jest nierównomierne. Oba indeksy zaczynają się od `account_id`, więc koszt zapytania zależy od wielkości konta, a nie całej tabeli.

## 7. Uproszczenia względem pełnych przepisów

- Brak przeliczeń walutowych. Faktura w walucie obcej nie ma VAT przeliczonego na PLN.
- Tylko polski NIP z sumą kontrolną. Brak numerów VAT UE i nabywców bez NIP.
- Brak KSeF, JPK, MPP oraz pól takich jak termin czy forma płatności.
- Brak uwierzytelniania. Konto sprzedawcy identyfikuje nagłówek `X-Account-Id` (UUID), szczegóły w [schema.md](schema.md).
- Przyczyna korekty jest opcjonalna, bo specyfikacja jej nie wymaga.
