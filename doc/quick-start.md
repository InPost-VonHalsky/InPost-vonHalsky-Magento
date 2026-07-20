# VonHalsky — Instrukcja

> 🇬🇧 English version: [quick-start.en.md](./quick-start.en.md)

`inpost-vonhalsky/module-magento` · Magento 2.4.6–2.4.8 · v 1.0.1

> **Ten przewodnik przeprowadzi Cię przez minimum wymagane** do opublikowania pierwszej oferty i rozpoczęcia odbierania zamówień z VonHalsky.

## Spis treści

- [Ważne — atrybuty wymiarów, EAN i marki](#ważne--zanim-zaczniesz-atrybuty-wymiarów)
- [Cron robi całą pracę za Ciebie](#cron-robi-całą-pracę-za-ciebie)
- [Wymagania wstępne](#wymagania-wstępne)
- [Instalacja modułu](#instalacja-modułu)
1. [Weryfikacja instalacji](#1-weryfikacja-instalacji)
2. [Połączenie z API InPost](#2-połączenie-z-api-inpost)
   - [Productization — automatyczne uzupełnianie danych oferty](#productization--automatyczne-uzupełnianie-danych-oferty-z-katalogu-inpost)
     - [Włączanie i wyłączanie Productization](#włączanie-i-wyłączanie-productization)
     - [Dopasowanie atrybutów po nazwie (fallback)](#dopasowanie-atrybutów-po-nazwie-fallback)
   - [Środowisko produkcyjne — zmiana URL-i API](#środowisko-produkcyjne--zmiana-url-i-api)
3. [Synchronizacja i mapowanie kategorii](#3-synchronizacja-i-mapowanie-kategorii)
4. [Publikacja oferty](#4-publikacja-oferty)
   - [Aktualizacja danych opublikowanej oferty](#aktualizacja-danych-opublikowanej-oferty)
5. [Odbiór zamówień](#5-odbiór-zamówień)
6. [Statusy ofert — co dalej](#6-statusy-ofert--co-dalej)
   - [Wznowienie oferty (Reopen)](#wznowienie-oferty-reopen)
   - [Command Status — status polecenia wysłania oferty](#command-status--status-polecenia-wysłania-oferty)
7. [Najczęstsze problemy](#7-najczęstsze-problemy)
8. [Zadania cron — harmonogram](#zadania-cron--harmonogram)
9. [Mapowanie sposobu wysyłki](#mapowanie-sposobu-wysyłki)
10. [Integracja z modułem ShipX (Smartmage_Inpost)](#integracja-z-modułem-shipx-smartmage_inpost)

---

## Ważne — zanim zaczniesz (atrybuty wymiarów)

Magento standardowo nie posiada atrybutów odpowiadających za **szerokość, długość i wysokość** produktu. Przed wystawieniem ofert utwórz te atrybuty w katalogu Magento, a następnie wskaż je w **Stores → Configuration → InPost → Offer Defaults**. Jeżeli dana kategoria wymaga atrybutów logistycznych, pola te muszą być uzupełnione — brak któregokolwiek z wymaganych atrybutów spowoduje błąd walidacji na stronie InPost i uniemożliwi publikację oferty.

### Jak stworzyć atrybuty wymiarów i wagi w Magento

1. Przejdź do **Stores → Attributes → Product** i kliknij **Add New Attribute**.
2. Utwórz kolejno cztery atrybuty:

| Attribute Code | Default Label | Input Type | Uwaga |
|----------------|---------------|------------|-------|
| `inpost_width` | Szerokość (mm) | Text Field | Wartość w milimetrach |
| `inpost_height` | Wysokość (mm) | Text Field | Wartość w milimetrach |
| `inpost_length` | Długość (mm) | Text Field | Wartość w milimetrach |
| `inpost_weight` | Waga (g) | Text Field | Wartość w gramach |

3. Dla każdego atrybutu ustaw **Scope** na `Global` i **Used in Product Listing** na `Yes`.
4. Dodaj atrybuty do używanego **Attribute Set** (**Stores → Attributes → Attribute Set**).
5. Wskaż je w **Stores → Configuration → InPost → Offer Defaults → Product Information** w odpowiednich polach (Width, Height, Length, Weight).

Po tej konfiguracji sprzedawca wypełnia wymiary i wagę bezpośrednio na karcie produktu w Magento — moduł automatycznie przekazuje te wartości do każdej nowej oferty.

### Gdzie na karcie produktu wprowadza się EAN, markę i kod producenta

Magento nie ma wbudowanych pól EAN ani marki — wymagają one dedykowanych atrybutów, podobnie jak wymiary. Utwórz je tak samo jak powyżej (lub użyj istniejących atrybutów jeśli je masz), a następnie wskaż je w **Offer Defaults → Product Information**:

| Pole w Offer Defaults | Co zmapować |
|-----------------------|-------------|
| **EAN attribute** | Atrybut Magento z kodem EAN produktu (musi być numeryczny) |
| **Brand attribute** | Atrybut z marką produktu (np. `manufacturer` lub własny) |
| **Manufacturer product number** | Atrybut z kodem producenta / MPNem |

Po zmapowaniu sprzedawca wypełnia te pola na karcie produktu (**Catalog → Products → edycja produktu**) w sekcji z atrybutami — moduł pobierze je automatycznie przy tworzeniu oferty.

> **EAN i/lub kod producenta + marka.** Merchant nie musi uzupełniać obu naraz — może wystawić produkt, podając **EAN**, albo **kod producenta i markę**. Jeśli produkt ma numeryczny EAN, moduł dodatkowo wykorzysta go do automatycznego uzupełniania danych oferty z katalogu InPost (zobacz [Productization](#productization--automatyczne-uzupełnianie-danych-oferty-z-katalogu-inpost)).

---

## Cron robi całą pracę za Ciebie

Po poprawnej konfiguracji wszystkie synchronizacje z InPost odbywają się automatycznie — kategorie, statusy ofert, zamówienia, zmiany cen i stanów. **Ręcznie robisz tylko: konfigurację połączenia oraz mapowanie kategorii i atrybutów** — po tym wystawienie ofert i ich aktualizacje są w pełni automatyczne.

### Czas synchronizacji

| Kategorie | Zdarzenia i statusy | Nowe zamówienia | Zmiany ofert |
|-----------|---------------------|-----------------|--------------|
| codziennie 02:00 | co 15 min | co 10 min | co 5 min |

---

## Przepływ

**1 Weryfikacja → 2 Konfiguracja API → 3 Kategorie → 4 Publikacja oferty → 5 Zamówienia**

---

## Wymagania wstępne

- Magento 2.4.6–2.4.8 (Open Source / Commerce)
- PHP 8.1+
- Moduł zainstalowany i włączony
- Cron Magento skonfigurowany i działający
- Client ID + Client Secret od InPost

---

## Instalacja modułu

Kod modułu jest dostępny w repozytorium **[github.com/InPost-VonHalsky/InPost-vonHalsky-Magento](https://github.com/InPost-VonHalsky/InPost-vonHalsky-Magento)**. Zalecany sposób instalacji to dodanie go jako zależności przez **Composer** — szczegółową instrukcję (repozytorium VCS, zależność SDK, `setup:upgrade`) znajdziesz w README repozytorium.

Po zainstalowaniu przejdź do kroku [1 Weryfikacja instalacji](#1-weryfikacja-instalacji) poniżej, aby potwierdzić, że moduł jest widoczny w panelu administratora.

---

## 1 Weryfikacja instalacji

Po poprawnej instalacji w menu administratora pojawia się nowy wpis **VonHalsky** z pozycjami: Category Mapping, Offers i Orders.

![Magento Admin — sidebar VonHalsky](screenshots/01-admin-sidebar.png)

> **Cron jest wymagany.** Bez działającego crona żadne automatyczne synchronizacje nie będą się wykonywać.

---

## 2 Połączenie z API InPost

Przejdź do strony konfiguracji:

**Stores → Configuration → InPost → VonHalsky Configuration**

1. Wpisz **Client ID** i **Client Secret** — dane dostarczone przez InPost. Kliknij **Save Config** przed użyciem przycisków.
2. Sprawdź **URL-e API** — domyślnie wskazują na staging. Na produkcji zamień je na właściwe adresy.
3. Kliknij **„Connect"** — inicjuje przepływ OAuth2. Po udanym połączeniu lista organizacji ładuje się automatycznie.
4. Kliknij **„Test Connection"** — weryfikuje token i dostępność endpointów. Zielony komunikat = gotowość do pracy.
5. Wybierz **organizację (Organization ID)** — jeśli lista jest pusta, kliknij **Refresh Organizations**.
6. **Jeśli komunikat po „Test Connection" nie jest pozytywny** (czerwony komunikat błędu, brak tokenu) — sprawdź poprawność **Client ID / Client Secret**, upewnij się że **URL-e API** wskazują właściwe środowisko (staging/produkcja) i kliknij **„Connect"** ponownie. Jeśli problem się powtarza, zobacz sekcję [Najczęstsze problemy](#7-najczęstsze-problemy).

![API Settings — dane uwierzytelniające i inicjalizacja połączenia OAuth2](screenshots/02-api-settings.png)

| Pole | Wartość domyślna (staging) |
|------|---------------------------|
| API URL | `https://stage-api.inpost-group.com/inpsa` |
| Authorization Service URL | `https://stage-account.inpost-group.com/oauth2/authorize` |

### Offer Defaults — zalecana konfiguracja wstępna

W sekcji **Offer Defaults** mapujesz atrybuty produktów Magento na pola oferty InPost (nazwa, marka, EAN, wymiary, waga) oraz uzupełniasz domyślne dane producenta wymagane przez GPSR. Im więcej skonfigurujesz tutaj, tym mniej ręcznej pracy przy każdej ofercie.

![Offer Defaults — domyślna polityka zwrotów i reklamacji](screenshots/03-offer-defaults.png)

![Offer Defaults → Product Information — mapowanie atrybutów oferty (nazwa, marka, EAN, wymiary) oraz domyślne dane producenta i GPSR](screenshots/22-offer-defaults-product-info.png)

*Pełny formularz Product Information — mapowanie atrybutów, domyślna polityka zwrotów/reklamacji i sekcja GPSR and Manufacturer Details*

### Productization — automatyczne uzupełnianie danych oferty z katalogu InPost

Funkcja **Productization** automatycznie uzupełnia pola oferty danymi z katalogu produktów InPost na podstawie kodu EAN produktu. Działa zarówno przy ręcznym tworzeniu oferty (Ścieżka B), jak i przy masowym wystawieniu z katalogu (Ścieżka A).

![Offer Defaults — Product Information z włączoną Productization](screenshots/Productization.png)

*Sekcja Product Information — opcje Productization i fallback dopasowania atrybutów*

#### Włączanie i wyłączanie Productization

Funkcję kontroluje przełącznik **Enable Productization (auto-prefill from InPost catalog)**:

- **Yes (domyślnie)** — przy każdym tworzeniu oferty moduł odpytuje API InPost (`/hints`) po EAN produktu i wstępnie uzupełnia pola formularza: nazwę, markę, model, opis, wymiary. Wartości można edytować przed wysłaniem.
- **No** — Productization jest wyłączona. Pola oferty uzupełniane są wyłącznie z mapowań atrybutów Magento skonfigurowanych w Offer Defaults.

> **Kiedy wyłączyć?** Jeśli Twoje produkty nie mają kodów EAN (produkty własne, rękodzielnicze) lub nie chcesz korzystać z katalogu InPost — wyłącz Productization, aby uniknąć zbędnych wywołań API.

#### Dopasowanie atrybutów po nazwie (fallback)

Przełącznik **Match hint attributes by name (fallback)** kontroluje sposób, w jaki moduł dopasowuje atrybuty zwrócone przez `/hints` do atrybutów kategorii InPost w formularzu oferty:

- **Yes (zalecane)** — moduł próbuje dopasować atrybut najpierw po **ID**, a jeśli to nie zadziała — po **nazwie** (np. „Kolor", „Rodzaj"). Endpoint `/hints` często zwraca ID atrybutów z innej przestrzeni katalogu niż ta powiązana z wybraną kategorią — fallback po nazwie zapewnia, że wartości zostają uzupełnione mimo tej rozbieżności.
- **No** — moduł stosuje wyłącznie dopasowanie po ID. Atrybuty z innym ID są pomijane, nawet jeśli nazwa pasuje. Bezpieczniejsze jeśli zaobserwujesz nieprawidłowe wartości wypełniane w polach wskutek kolizji nazw.

#### Formularz tworzenia oferty a Productization

Przy ręcznym tworzeniu oferty (**VonHalsky → Offers → Add New Offer**) po wybraniu produktu z modala otwiera się pełny formularz oferty. W tym momencie Productization działa w tle:

1. Moduł odczytuje EAN wybranego produktu Magento (z atrybutu skonfigurowanego w **EAN attribute**).
2. Wysyła zapytanie do API InPost (`/hints`), które zwraca dane z katalogu: nazwę, markę, model, opis, wymiary.
3. Pola formularza zostają wstępnie uzupełnione — możesz je edytować przed wysłaniem.

#### Auto-tworzenie mapowania kategorii

Jeśli wybrany produkt **nie ma jeszcze zmapowanej kategorii InPost**, formularz oferty i tak się otwiera. Gdy wybierzesz kategorię InPost w formularzu i zapiszesz ofertę — mapowanie kategorii dla produktu zostaje **utworzone automatycznie**. Nie musisz wcześniej ręcznie przechodzić do panelu Category Mapping — moduł rejestruje powiązanie w tle.

> Mapowanie utworzone w ten sposób jest identyczne z tym zakładanym ręcznie w **VonHalsky → Category Mapping** i będzie od razu widoczne w panelu mapowań.

#### Ustawienia

| Pole | Opis |
|------|------|
| **Enable Productization** | Włącza/wyłącza automatyczne uzupełnianie z katalogu InPost — domyślnie **Yes** |
| **Match hint attributes by name (fallback)** | Gdy dopasowanie po ID atrybutu zawiedzie, próbuje dopasować po nazwie — domyślnie **Yes** (zalecane) |
| **EAN attribute** | Atrybut Magento zawierający kod EAN — **musi być numeryczny**; wartości alfanumeryczne (SKU, GTIN z literami) są ignorowane i Productization jest pomijana |

> **Wymagania:** EAN musi być numeryczny (wyłącznie cyfry). Productization jest pomijana jeśli EAN jest pusty lub nie jest numeryczny. Funkcja wymaga aktywnego połączenia API.

### Cron Settings — weryfikacja harmonogramu

Sprawdź, że wszystkie cztery zadania cron są włączone i mają właściwy harmonogram.

![Cron Settings — domyślne harmonogramy wszystkich czterech zadań synchronizacji](screenshots/04-cron-settings.png)

### Środowisko produkcyjne — zmiana URL-i API

Moduł domyślnie wskazuje na środowisko **staging** InPost. Przed przejściem na produkcję zamień adresy API w konfiguracji.

**Stores → Configuration → InPost → VonHalsky Configuration → API Settings**

![API Settings — pola URL (domyślnie staging)](screenshots/19-api-settings-production.png)

| Pole | Staging (domyślny) | Produkcja |
|------|--------------------|-----------|
| API URL | `https://stage-api.inpost-group.com/inpsa` | `https://api.inpost-group.com/inpsa` |
| Authorization Service URL | `https://stage-account.inpost-group.com/oauth2/authorize` | `https://account.inpost-group.com/oauth2/authorize` |
| User Organizations Endpoint | `https://stage-api.inpost-group.com/organizations` | `https://api.inpost-group.com/organizations` |

**Procedura przejścia na produkcję:**

1. Zamień wszystkie trzy URL-e na adresy produkcyjne w tabeli powyżej.
2. Kliknij **Save Config**.
3. Kliknij **Connect** — inicjuje nowy przepływ OAuth2 dla środowiska produkcyjnego.
4. Kliknij **Test Connection** — zielony komunikat potwierdza poprawne połączenie.
5. Wybierz organizację produkcyjną z listy (może się różnić od staging).

> **Uwaga:** Token OAuth2 jest powiązany ze środowiskiem. Po zmianie URL-i musisz przejść przez Connect ponownie — stary token staging nie działa w produkcji.

---

## 3 Synchronizacja i mapowanie kategorii

InPost posiada własne drzewo kategorii, które cron pobiera automatycznie każdej nocy o 02:00. Po pierwszym uruchomieniu crona kategorie pojawią się w panelu — wtedy możesz je zmapować do kategorii Magento.

> **Cron pobiera kategorie automatycznie co noc.** Nie musisz nic robić — po pierwszym wykonaniu crona drzewo kategorii InPost pojawi się automatycznie w panelu Category Mapping.

### Mapowanie kategorii — panel admina

**VonHalsky → Category Mapping**

1. **Nawiguj po drzewie kategorii InPost** (panel lewy) — rozwijaj węzły, aby dotrzeć do kategorii liściastych — tylko je można mapować.
2. **Skorzystaj z wyszukiwarki kategorii** — wpisz min. 2 znaki w pole nad drzewem, aby od razu znaleźć kategorię po nazwie (częściowe dopasowanie, wielkość liter bez znaczenia). Każdy wynik pokazuje nazwę kategorii i ścieżkę nadrzędną (np. Moda / Odzież / Odzież damska). Kliknij wynik — formularz otworzy się automatycznie. Wyczyszczenie pola przywraca pełne drzewo.
3. **Kliknij kategorię liścia** → otwiera się formularz edycji — widoczne pola: Category Name, InPost Category ID (read-only), Parent Category, Language.
4. W polu **„Magento Categories"** wybierz kategorie Magento — relacja N:M — jedna kategoria InPost może być powiązana z wieloma kategoriami Magento.
5. **Zmapuj atrybuty InPost na atrybuty Magento** — w siatce InPost Attribute Mapping przypisz atrybuty Magento jako domyślne źródła wartości.
6. Kliknij **Save & Continue Edit**.

![Category Mapping — drzewo InPost + siatka atrybutów](screenshots/05-category-mapping.png)

*Edycja kategorii liściastej — po lewej drzewo nawigacyjne InPost, po prawej lista atrybutów wymaganych dla tej kategorii*

![Edit InPost Category — General Information](screenshots/06-edit-category.png)

*Formularz edycji — pole „Magento Categories" czeka na przypisanie*

![Magento Categories — wybór z drzewa](screenshots/07-magento-categories.png)

*Rozwinięte drzewo z zaznaczoną odpowiednią kategorią Magento*

![Kategoria + siatka atrybutów (Kolor → color, Materiał → material)](screenshots/08-category-attributes.png)

*Gotowe mapowanie — kategoria Magento przypisana, atrybuty wymagane zmapowane*

#### Jak zmapować pojedynczy atrybut?

W siatce kliknij **Edit** przy wybranym atrybucie InPost, aby otworzyć formularz mapowania i wybrać odpowiedni atrybut Magento z listy.

![InPost Attribute Mapping — kolumna Action z linkiem Edit przy każdym atrybucie](screenshots/23-category-attribute-edit-link.png)

*Link „Edit" w kolumnie Action otwiera formularz mapowania dla wybranego atrybutu*

![Edit Attribute Mapping — Kolor → Color (color)](screenshots/09-attribute-mapping.png)

*Formularz mapowania atrybutu — górna część: dane InPost (read-only), dolna: wybór atrybutu Magento*

> **Brak mapowania kategorii = błąd walidacji oferty.** Oferta bez przypisanej kategorii InPost zostanie odrzucona przez API. Mapowanie atrybutów jest opcjonalne, ale bez niego wartości atrybutów trzeba wypełniać ręcznie w każdej ofercie.

---

## 4 Publikacja oferty

Są dwie ścieżki tworzenia ofert. **Ścieżka A (masowa)** jest szybsza — drafty tworzone są automatycznie z danych produktów Magento.

### Ścieżka A — masowe wystawienie z katalogu produktów

*Zalecana metoda. Drafty tworzone automatycznie z danych Magento.*

1. **Catalog → Products** — zaznacz produkty do wystawienia — checkboxy przy wielu produktach jednocześnie.
2. **Actions → „Wystaw na VonHalsky"** — z rozwijanej listy akcji. System przeniesie Cię do strony potwierdzenia.
3. **Strona potwierdzenia** — sprawdź ostrzeżenia i kliknij **„Create Draft Offer(s)"** — produkty bez mapowania kategorii są blokowane. Produkty z ostrzeżeniami (Warning) otrzymają draft. Wybierz właściwy Store / Organization.
4. **Drafty zostają utworzone** → przejdź do **VonHalsky → Offers** — każdy produkt dostaje draft oferty ze wstępnie uzupełnionymi danymi (z Offer Defaults).

> **Ile produktów można wystawić za jednym razem?** Moduł nie narzuca własnego limitu — przetworzy tyle produktów, ile zostało zaznaczonych w gridzie. Praktyczne ograniczenie wynika z paginacji Magento: domyślnie grid wyświetla do 200 produktów na stronę. Aby wystawić więcej, wystarczy powtórzyć akcję dla kolejnych stron. Dla bardzo dużych katalogów (tysiące produktów) zaleca się wystawianie partiami po kilkaset, aby uniknąć przekroczenia limitu czasu żądania HTTP.

![Catalog → Products — Actions → Wystaw na VonHalsky](screenshots/10-actions-wystaw.png)

*Pozycja „Wystaw na VonHalsky" na dole listy Actions*

![Wystaw na VonHalsky — Potwierdzenie](screenshots/11-potwierdzenie.png)

*Produkty z Warning dostaną drafty; zablokowane zostaną pominięte*

> **Warning nie blokuje tworzenia draftu** — brakujące wartości atrybutów uzupełnisz ręcznie w formularzu oferty przed wysłaniem.

![VonHalsky → Offers — nowo utworzone drafty](screenshots/12-nowe-drafty.png)

*Nowe drafty czekają na odznaczenie „Mark as Draft"*

> **Poprawne mapowanie = zero ręcznej obsługi.** Jeśli kategorie i atrybuty były zmapowane, drafty mają już kompletne dane. Zaznacz wszystkie oferty i użyj **Actions → Unmark as Draft** — cron wyśle je do InPost automatycznie w ciągu 5 minut.

> Jeśli atrybuty nie były zmapowane, każdą ofertę trzeba otworzyć i uzupełnić brakujące pola ręcznie przed odznaczeniem Mark as Draft.

### Ścieżka B — ręczne tworzenie pojedynczej oferty

**VonHalsky → Offers → Add New Offer**

![New Offer — sekcja General](screenshots/13-new-offer-general.png)

*Toggle Mark as Draft domyślnie włączony*

![Modal — Choose product](screenshots/14-choose-product.png)

*Wyszukaj po nazwie lub SKU, zaznacz i kliknij Choose Product*

> **Jak działa toggle „Mark as Draft"**
> - **Włączony** — oferta istnieje tylko lokalnie w Magento, nie jest wysyłana do InPost. Edytujesz swobodnie.
> - **Wyłączony** — cron Sync Updated Offers (co 5 min) wykrywa zmianę i wysyła ofertę do API InPost.

![New Offer — pełny formularz z atrybutami InPost (NOT MAPPED)](screenshots/15-new-offer-form.png)

*Po wybraniu produktu i kategorii pojawiają się atrybuty InPost — pola NOT MAPPED wymagają ręcznego uzupełnienia*

#### Co wypełnić w formularzu oferty

| Sekcja formularza | Co wypełnić | Uwaga |
|-------------------|-------------|-------|
| General / Mark as Draft | Wybierz produkt, sklep i organizację. Toggle Mark as Draft domyślnie włączony — wyłącz gdy oferta gotowa | |
| InPost Category | Wybierz kategorię liściatą z drzewa InPost | Wymagane — determinuje listę atrybutów |
| Product / InPost Attributes | Nazwa, marka, SKU, EAN, opis, wymiary (mm), waga (g), atrybuty kategorii | Pola wymagane z gwiazdką; NOT MAPPED = brak mapowania |
| Price & Stock | Cena brutto, waluta, ilość, jednostka | Wymagane |
| Manufacturer / GPSR | Dane producenta (nazwa, adres, email, telefon), CE, info bezpieczeństwa | Obowiązkowe dla towarów fizycznych w UE |
| Images | Min. 1 zdjęcie produktu | Brak zdjęć może skutkować błędem walidacji |

> **Edycja produktu w katalogu Magento → automatyczna aktualizacja oferty.** Gdy oferta jest już wysłana (Mark as Draft wyłączony), każda zmiana produktu w Magento jest automatycznie propagowana do InPost przez cron co 5 min. Nie musisz wracać do panelu ofert.

### Aktualizacja danych opublikowanej oferty

Opublikowanej oferty **nie edytuje się bezpośrednio** — zmiany wprowadza się w katalogu Magento, a moduł propaguje je automatycznie do InPost.

| Co zmienić | Gdzie to zrobić | Kiedy pojawi się w InPost |
|------------|-----------------|---------------------------|
| **Cena** | **Catalog → Products** → edycja produktu → pole Price | Co 5 min (cron Sync Updated Offers) |
| **Stan magazynowy** | **Catalog → Products** → edycja produktu → sekcja Quantity | Co 5 min (cron Sync Updated Offers) |
| **Zdjęcia** | **Catalog → Products** → edycja produktu → zakładka **Images and Videos** — dodaj, usuń lub zmień kolejność zdjęć | Co 5 min (cron Sync Updated Offers) |
| **Pozostałe atrybuty oferty** | Edycja bezpośrednio w formularzu oferty (**VonHalsky → Offers → edycja**) — zapisanie formularza oznacza ofertę do synchronizacji | Co 5 min (cron Sync Updated Offers) |

> Zdjęcia na ofercie w InPost odzwierciedlają galerię produktu w Magento. Jeśli chcesz dodać lub usunąć zdjęcie — wejdź na kartę produktu, a nie na formularz oferty. Pamiętaj, że zdjęcia muszą być serwowane pod adresem **HTTPS** — obrazy po HTTP są odrzucane przez API InPost.

### Wysyłanie oferty do InPost

| „Send" w formularzu | Bulk action „Send Offers" | Automatycznie przez cron |
|---------------------|--------------------------|--------------------------|
| Najszybsza opcja dla pojedynczej oferty. Kliknij Save, a następnie Send. | Z listy ofert zaznacz wiele → Actions → Send Offers. | Co 5 min cron wysyła oferty z odznaczonym Mark as Draft. |

### Co się dzieje po wysłaniu?

```
DRAFT → SENT → CREATED → PUBLISHED
```

Statusy aktualizowane automatycznie przez cron zdarzeń co 15 minut. Jeśli pojawi się **VALIDATION ERRORS** — otwórz ofertę i sprawdź pole *Validation Errors* na formularzu. W przypadku **REJECTED** — sprawdź pole *Rejection Reasons*.

![VonHalsky → Offers — lista ofert](screenshots/16-lista-ofert.png)

*Lista ofert — kolumny Status i Validation Status pokazują aktualny stan każdej oferty*

---

## 5 Odbiór zamówień

**VonHalsky → Orders**

> **Zamówienia pojawiają się automatycznie.** Cron pobiera nowe zamówienia z API InPost co 10 minut i zapisuje je w Magento. Cron zdarzeń (co 15 min) aktualizuje ich statusy. Nie musisz wykonywać żadnej akcji.

![VonHalsky → Orders — lista zamówień](screenshots/17-lista-zamowien.png)

*Lista zamówień — przycisk Sync Orders (prawy górny róg) pozwala wymusić synchronizację bez czekania na cron*

### Co oznaczają kolumny?

| Kolumna | Opis |
|---------|------|
| Order # | Numer zamówienia Magento |
| InPost Order ID | Identyfikator zamówienia z InPost API |
| Magento Status | Aktualny status zamówienia w Magento |
| InPost Event | Ostatnie zdarzenie z InPost (np. ORDER_ACCEPTED, ORDER_SHIPPED) |
| Grand Total | Wartość zamówienia |
| Customer Email | Email kupującego |
| Event Date | Data ostatniego zdarzenia InPost |

![Widok szczegółowy — Order History & Events](screenshots/18-order-history.png)

*Sekcja Order History & Events — chronologiczna lista zdarzeń InPost dla danego zamówienia*

Kliknięcie w wiersz zamówienia otwiera widok szczegółowy. Historia zdarzeń InPost dostępna jest w sekcji **Order History & Events** na dole strony — przydatna przy śledzeniu statusu wysyłki.

---

## 6 Statusy ofert — co dalej

| Status | Znaczenie | Następna akcja |
|--------|-----------|----------------|
| **DRAFT** | Oferta lokalna, niesynchronizowana z API | Uzupełnij pola i odznacz Mark as Draft — cron wyśle automatycznie |
| **SENT / CREATED** | Wysłano do InPost, trwa weryfikacja | Poczekaj — cron zdarzeń (co 15 min) zaktualizuje status |
| **PUBLISHED** | Oferta widoczna dla kupujących i sprzedaje | Aktualizuj ceny / stany w Magento — cron (co 5 min) wyśle zmiany automatycznie |
| **VALIDATION ERRORS** | API InPost odrzuciło ofertę — błędy walidacji danych | Otwórz ofertę → pole Validation Errors → popraw → odznacz Mark as Draft |
| **REJECTED** | Oferta odrzucona przez moderację InPost | Otwórz ofertę → pole Rejection Reasons → popraw → odznacz Mark as Draft |
| **SOLD OUT** | Stan magazynowy = 0 | Uzupełnij stan w Magento — cron automatycznie zaktualizuje ofertę |
| **CLOSED** | Oferta zamknięta ręcznie lub przez InPost | Użyj akcji „Reopen" z listy ofert, jeśli chcesz wznowić sprzedaż |

### Wznowienie oferty (Reopen)

Oferta w statusie **CLOSED** może zostać wznowiona bez tworzenia nowej — zarówno pojedynczo, jak i masowo.

**Pojedyncza oferta:**
1. Przejdź do **VonHalsky → Offers** i otwórz ofertę ze statusem CLOSED.
2. Kliknij przycisk **„Reopen"** w prawym górnym rogu formularza.
3. Żądanie zostaje wysłane do API InPost. Potwierdzenie zawiera **Command ID** — oznacza to, że operacja jest asynchroniczna.
4. Cron zdarzeń (co 15 min) odbierze zmianę statusu i zaktualizuje ofertę w Magento — po chwili status zmieni się na **PUBLISHED** (jeśli oferta przeszła walidację InPost).

**Masowe wznowienie:**
1. Na liście ofert (**VonHalsky → Offers**) zaznacz checkboxy przy ofertach CLOSED.
2. Z listy **Actions** wybierz **„Reopen Offers"**.
3. System przetworzy każdą zaznaczoną ofertę i wyświetli podsumowanie z liczbą wysłanych żądań.

> **Warunki Reopen:** akcja działa wyłącznie na ofertach ze statusem CLOSED i z przypisanym InPost Offer ID (oferta musiała być wcześniej wysłana do API). Próba wznowienia oferty w innym statusie zakończy się komunikatem błędu.

> **Wymagane uprawnienie ACL:** `Inpost_VonHalsky::reopen` — jeśli przycisk Reopen nie jest widoczny, sprawdź role użytkownika admina.

> **Aktualizacje cen i stanów są w pełni automatyczne.** Wystarczy zmienić cenę lub ilość produktu w Magento. Cron Sync Updated Offers (co 5 minut) wykrywa zmiany i wysyła je do API InPost bez żadnej akcji z Twojej strony.

### Command Status — status polecenia wysłania oferty

Na liście ofert (**VonHalsky → Offers**) widoczna jest kolumna **Command Status**. Pojawia się po wysłaniu oferty do API InPost i odzwierciedla stan asynchronicznego polecenia tworzenia oferty:

| Command Status | Znaczenie |
|----------------|-----------|
| **PENDING** | Polecenie zostało wysłane — InPost jeszcze je przetwarza |
| **SUCCESS** | InPost potwierdził utworzenie oferty — status oferty zaktualizuje się automatycznie (np. CREATED, PUBLISHED) |
| **FAILURE** | InPost odrzucił polecenie — oferta **nie została utworzona** po stronie InPost |

#### Co oznacza FAILURE?

FAILURE oznacza, że InPost odebrał żądanie, ale **nie zdołał przetworzyć go poprawnie** — oferta nie powstała w systemie InPost. Nie jest to błąd sieciowy ani problem z Magento. Przyczyna leży po stronie platformy lub danych oferty.

**Najczęstsze przyczyny:**
- Zdjęcia produktu nie są dostępne pod adresem **HTTPS** — InPost odrzuca obrazy serwowane po HTTP.
- Wartości atrybutów oferty (nazwa, opis, parametry) **przekraczają limity długości** pola InPost.

#### Automatyczne ponawianie prób

Cron **SyncPendingCommands** (co 3 minuty) monitoruje oferty z Command Status PENDING. Gdy wykryje FAILURE:

1. Czyści przypisany identyfikator oferty InPost (oferta nie istnieje — brak ID do zachowania).
2. Zwiększa licznik prób o 1.
3. Ponownie wysyła polecenie tworzenia oferty do API.

Cykl powtarza się automatycznie maksymalnie **3 razy** (wartość domyślna, konfigurowalna w **Stores → Configuration → InPost → Cron Settings → Create Command Max Retries**).

#### Status ERROR_NOT_CREATED

Jeśli po 3 nieudanych próbach oferta nadal nie zostaje utworzona, moduł **zaprzestaje dalszych prób** i zmienia status oferty na:

> **Error — Offer Not Created**

Oferta pozostaje w Magento z tym statusem. Nie jest usuwana — wymaga ręcznej interwencji:

1. Zidentyfikuj przyczynę (sprawdź logi `var/log/inpost_vonhalsky.log` i `var/log/inpost_debug.log`).
2. Popraw dane: zamień URL-e zdjęć na HTTPS lub skróć zbyt długie wartości atrybutów.
3. Otwórz ofertę w panelu (**VonHalsky → Offers → Edit Offer**), zaznacz **Mark as Draft → wyłącz** (odznacz) i zapisz — cron ponownie wyśle ofertę.

---

## 7 Najczęstsze problemy

| Problem | Rozwiązanie |
|---------|-------------|
| "No valid access token" / brak połączenia | Stores → Configuration → InPost → sprawdź Client ID / Secret → kliknij Connect ponownie |
| Brak kategorii w formularzu oferty | Poczekaj na nocny cron kategorii (02:00) lub skontaktuj się z adminem serwera |
| Oferty / zamówienia nie pojawiają się lub nie aktualizują | Sprawdź u administratora czy cron Magento jest skonfigurowany i działa poprawnie |
| Oferta z błędem VALIDATION ERRORS | VonHalsky → Offers → Edit Offer → pole Validation Errors na formularzu oferty |
| Admin menu VonHalsky niewidoczne | Sprawdź uprawnienia ACL użytkownika: `Inpost_VonHalsky::root` |
| Zmiany konfiguracji nie działają | System → Cache Management → Flush Magento Cache |

### Logi modułu

| Log | Zawartość |
|-----|-----------|
| `var/log/inpost_vonhalsky.log` | Błędy API, synchronizacja |
| `var/log/inpost_debug.log` | Szczegółowy log (włącz Extended Logs w konfiguracji) |
| `var/log/system.log` | Logi Magento |
| `var/log/exception.log` | Wyjątki Magento |

---

## Zadania cron — harmonogram

Harmonogramy konfigurujesz w: **Stores → Configuration → InPost → VonHalsky Configuration → Cron Settings**

| Zadanie | Harmonogram | Co robi |
|---------|-------------|---------|
| `inpost_vonhalsky_sync_categories` | Codziennie 02:00 | Pobiera drzewo kategorii i atrybutów z API InPost |
| `inpost_vonhalsky_sync_events` | Co 15 minut | Aktualizuje statusy ofert i zamówień na podstawie zdarzeń API |
| `inpost_vonhalsky_sync_orders` | Co 10 minut | Pobiera nowe zamówienia z InPost i zapisuje je w Magento |
| `inpost_vonhalsky_sync_updated_offers` | Co 5 minut | Wysyła oferty zmienione lokalnie (ceny, stany) do API InPost |

---

## Mapowanie sposobu wysyłki

Gdy zamówienie ze statusem ACCEPTED trafi do Magento, moduł musi przypisać mu metodę wysyłki. Domyślnie używa **Flat Rate** — sekcja **Delivery Method Mapping** pozwala skierować zamówienia z paczkomatu i kuriera na właściwe metody.

**Stores → Configuration → InPost → VonHalsky Configuration → Delivery Method Mapping**

![Delivery Method Mapping — mapowanie APM i Courier na metody Magento](screenshots/20-delivery-method-mapping.png)

| Pole | Opis |
|------|------|
| **Shipping Method for APM (Parcel Locker)** | Metoda Magento dla zamówień do paczkomatu InPost |
| **Shipping Method for Courier** | Metoda Magento dla zamówień kurierskich InPost |
| **Fallback Shipping Method** | Metoda używana gdy typ dostawy jest nieznany |
| **Auto-create InPost Shipment (ShipX)** | Automatyczne tworzenie przesyłki ShipX po przyjęciu zamówienia (wymaga modułu Smartmage_Inpost) |

> **Jak działa mapowanie?** InPost API zwraca typ dostawy `APM` (paczkomat) lub `COURIER` (kurier). Moduł odczytuje go i przypisuje metodę wysyłki skonfigurowaną w odpowiednim polu. Dla paczkomatu dodatkowo zapisuje identyfikator punktu (Locker ID) w zamówieniu Magento.

---

## Integracja z modułem ShipX (Smartmage_Inpost)

Moduł **opcjonalnie** integruje się z `Smartmage_Inpost` — modułem do obsługi przesyłek InPost ShipX. Integracja jest **miękką zależnością** — VonHalsky kompiluje się i działa bez Smartmage, a ShipX włącza się automatycznie gdy moduł jest zainstalowany.

### Jak to działa

1. Zamówienie ze statusem ACCEPTED trafia z InPost do Magento (cron, co 10 min).
2. Moduł tworzy zamówienie Magento z metodą wysyłki z mapowania.
3. Jeśli metoda wysyłki to carrier Smartmage (`inpostlocker_*` lub `inpostcourier_*`) **i** opcja **Auto-create InPost Shipment** jest włączona → moduł wywołuje `Smartmage\Inpost\Model\ApiShipx\Service\Shipment\MassCreate` i tworzy przesyłkę ShipX automatycznie.
4. Błąd ShipX **nie cofa** tworzenia zamówienia — jest logowany i zamówienie pozostaje w Magento.

### Konfiguracja ShipX

1. Zainstaluj moduł `Smartmage_Inpost` w Magento.
2. W **Delivery Method Mapping** wybierz metody Smartmage (`inpostlocker_standard`, `inpostcourier_standard`) dla APM i Courier.
3. Włącz **Auto-create InPost Shipment (ShipX)** → `Yes`.
4. Kliknij **Save Config**.

> **Fallback bez Smartmage:** jeśli moduł Smartmage nie jest zainstalowany lub metoda wysyłki nie jest carrierem InPost, ShipX nie jest tworzony — zamówienie dostaje metodę Flat Rate lub inną skonfigurowaną jako fallback. Żadne zamówienie nie jest tracone.

### Identyfikator paczkomatu (Locker ID)

Dla zamówień z dostawą do paczkomatu (APM) moduł automatycznie odczytuje z API InPost identyfikator punktu odbioru (np. `KRA010`) i zapisuje go w zamówieniu Magento jako `inpost_locker_id`. Smartmage używa tego pola do wygenerowania etykiety z właściwym punktem odbioru.
