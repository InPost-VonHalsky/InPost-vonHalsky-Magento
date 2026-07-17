# Moduł VonHalsky dla Magento 2.4.6–2.4.8 (PHP 8.1+)

> 🇬🇧 English version: [README.md](./README.md)

Moduł VonHalsky łączy sklepy Magento 2 z usługami marketplace InPost. Synchronizuje oferty, kategorie, zamówienia i powiązane zdarzenia, dając sprzedawcom intuicyjne narzędzia administracyjne do zarządzania mapowaniami i monitorowania aktywności.

> ✨ **Produktyzacja — funkcja, która zmienia zasady gry.** Sztandarowa funkcja VonHalsky pobiera dane produktu wprost z katalogu InPost po numerze EAN (endpoint `/hints`) i automatycznie wypełnia całą ofertę — kategorię, atrybuty, markę i więcej. W praktyce **eliminuje to konieczność ręcznego mapowania kategorii i atrybutów**: wybierasz produkt, sprawdzasz wstępnie wypełnioną ofertę i publikujesz. Dodawanie ofert na marketplace staje się naprawdę szybkie i proste.

> 📦 **Dystrybucja.** Moduł jest publikowany na Packagist i instalowany przez Composer — patrz [Instalacja](#instalacja).

## Spis treści
- [Przewodnik użytkownika (Quick Start)](./doc/quick-start.md)
- [Instalacja](#instalacja)
- [Zadania cron](#zadania-cron)
- [Panel administracyjny i CLI](#panel-administracyjny-i-cli)

## Wymagania
- Magento Open Source / Adobe Commerce **2.4.6–2.4.8**
- PHP **8.1** lub nowszy
- Composer 2.x
- Poprawne dane OAuth2 VonHalsky (Client ID i Client Secret)
- Działający cron Magento oraz dostęp do CLI Magento (`bin/magento`)

## Instalacja

Moduł jest opublikowany na Packagist jako `inpost-vonhalsky/module-magento`, wraz z biblioteką SDK InPost. Instalacja to standardowe `composer require` — nie trzeba konfigurować żadnych `repositories`.

> 📚 **Osobne repozytorium SDK.** Biblioteka PHP SDK InPost jest utrzymywana w osobnym repozytorium — [InPost-vonHalsky-api-sdk-php](https://github.com/InPost-VonHalsky/InPost-vonHalsky-api-sdk-php) (Packagist: `inpostapi/inpost-vonhalsky-api-sdk-php`). Composer pobiera ją automatycznie jako zależność modułu; nie instalujesz jej osobno.

### 1. Zainstaluj moduł

Z katalogu głównego Magento:

```bash
composer require inpost-vonhalsky/module-magento
```

Composer rozwiązuje moduł i jego zależności (SDK InPost `inpostapi/inpost-vonhalsky-api-sdk-php` oraz `league/oauth2-client`) automatycznie z Packagist.

### 2. Włącz moduł i uruchom setup

```bash
bin/magento module:enable Inpost_VonHalsky
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

`bin/magento module:status Inpost_VonHalsky` powinno teraz pokazać moduł jako włączony.

### 3. Aktualizacja do nowej wersji

```bash
composer update inpost-vonhalsky/module-magento
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

## Dokumentacja

Pełny przewodnik użytkownika — instalacja, konfiguracja, codzienna obsługa i rozwiązywanie problemów — znajduje się w **[doc/quick-start.md](./doc/quick-start.md)**, wraz ze zrzutami ekranu w katalogu `doc/screenshots/`. Nowi sprzedawcy powinni zacząć właśnie tam i przechodzić przewodnik po kolei.

## Najważniejsze funkcje
- **Integracja OAuth2** – Bezpieczna obsługa tokenów i automatyczne odświeżanie przez `OAuth2Service`.
- **Zarządzanie organizacjami** – Pobieranie i cache'owanie dostępnych organizacji, z ręcznym odświeżaniem.
- **Panel administracyjny** – Dedykowane menu Magento dla Ofert, Mapowania Kategorii i Zamówień; mapowanie atrybutów oraz śledzenie zdarzeń obsługiwane są w ramach tych sekcji.
- **Wyszukiwarka kategorii** – Pole wyszukiwania nad drzewem kategorii InPost w Mapowaniu Kategorii; dopasowanie częściowe, bez rozróżniania wielkości liter, ze ścieżką (breadcrumb) i podświetlaniem wyników. Oparte na współdzielonym cache — zero zapytań do bazy po pierwszym załadowaniu.
- **Synchronizacja masowa** – Komendy CLI dla ofert, kategorii, zdarzeń i zamówień, z opcjami filtrowania (oraz trybem dry-run tam, gdzie ma zastosowanie).
- **Gotowość do automatyzacji** – Zadania cron automatycznie planują kluczowe synchronizacje (patrz tabela poniżej).
- **Solidna architektura** – Kod zorientowany na serwisy, z pełnym logowaniem, walidacją i obsługą błędów (`ApiErrorHandler`).

## Automatyzacja wysyłki (opcjonalnie — Smartmage InPost)

VonHalsky integruje się z modułem **Smartmage_Inpost** (metody dostawy InPost Paczkomat / Kurier oraz generowanie przesyłek ShipX). To **miękka zależność** — VonHalsky działa w pełni samodzielnie. Gdy moduł `Smartmage_Inpost` **jest** zainstalowany, zaakceptowane zamówienia z marketplace mogą być mapowane na przewoźników InPost, a ich **przesyłki ShipX (listy przewozowe / etykiety) generowane automatycznie** — dzięki czemu cały proces od zamówienia do wysyłki może działać bezobsługowo, bez ręcznego tworzenia etykiet. Konfiguracja mapowania przewoźników i automatycznego tworzenia przesyłek: **Stores → Configuration → VonHalsky → Delivery Method Mapping**.

## Zadania cron

| Zadanie | Domyślny harmonogram | Cel |
|---------|----------------------|-----|
| Kategorie | `0 2 * * *` (codziennie o 2:00) | Synchronizacja kategorii InPost |
| Zdarzenia | `*/15 * * * *` (co 15 min) | Synchronizacja zdarzeń ofert/zamówień |
| Zamówienia | `*/10 * * * *` (co 10 min) | Pobieranie zamówień z InPost |
| Zaktualizowane oferty | `*/5 * * * *` (co 5 min) | Ponowne wysyłanie ofert oznaczonych do synchronizacji |
| Oczekujące polecenia | `*/3 * * * *` (co 3 min) | Odpytywanie asynchronicznych poleceń tworzenia ofert; finalizacja/ponawianie |

Wszystkie harmonogramy są konfigurowalne w **Stores → Configuration → VonHalsky → Cron Settings**.

## Panel administracyjny i CLI
- Skonfiguruj dane dostępowe w **Stores → Configuration → VonHalsky → Configuration**. Użyj dostępnych przycisków, aby połączyć, przetestować i odświeżyć organizacje.
- Codzienną pracę wykonuj z menu administracyjnego **VonHalsky** (Oferty, Mapowanie Kategorii, Zamówienia).
- Uruchamiaj komendy konsolowe, np. `bin/magento inpost:categories:sync --clean` lub `bin/magento inpost:offer:send --all`, dla ręcznej kontroli.

Szczegółowe instrukcje, opcje i przykłady użycia znajdziesz w [przewodniku użytkownika](./doc/quick-start.md).

## Wsparcie i utrzymanie
- Logi zapisywane są w `var/log`, w tym `inpost_debug.log` dla diagnostyki specyficznej dla modułu.
- Zawsze czyść cache Magento po zmianach konfiguracji (`bin/magento cache:flush`).
- Przed eskalacją problemu sprawdź listę kontrolną w [przewodniku użytkownika](./doc/quick-start.md).

**Potrzebujesz pomocy?** W razie problemów skontaktuj się ze wsparciem API InPost pod adresem **apiportal@inpost.pl**. Dołącz wersję modułu, wersję Magento oraz odpowiednie fragmenty z `var/log/inpost_debug.log`.

---
*Namespace modułu: `Inpost_VonHalsky`*
