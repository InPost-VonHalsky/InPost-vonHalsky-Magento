# VonHalsky — User Guide

`inpost-vonhalsky/module-magento` · Magento 2.4.6–2.4.8 · v 1.0.1

> 🇵🇱 Wersja polska: [quick-start.md](./quick-start.md)

> **This guide walks you through the minimum required** to publish your first offer and start receiving orders from VonHalsky.

## Table of Contents

- [Important — dimension attributes, EAN and brand](#important--before-you-start-dimension-attributes)
- [Cron does all the work for you](#cron-does-all-the-work-for-you)
- [Prerequisites](#prerequisites)
- [Module installation](#module-installation)
1. [Verify the installation](#1-verify-the-installation)
2. [Connect to the InPost API](#2-connect-to-the-inpost-api)
   - [Productization — auto-fill offer data](#productization--auto-fill-offer-data-from-the-inpost-catalog)
     - [Enabling and disabling Productization](#enabling-and-disabling-productization)
     - [Match attributes by name (fallback)](#match-attributes-by-name-fallback)
   - [Production environment — changing API URLs](#production-environment--changing-api-urls)
3. [Category synchronisation and mapping](#3-category-synchronisation-and-mapping)
4. [Publishing an offer](#4-publishing-an-offer)
   - [Updating a published offer](#updating-a-published-offer)
5. [Receiving orders](#5-receiving-orders)
6. [Offer statuses — what next](#6-offer-statuses--what-next)
   - [Reopening an offer](#reopening-an-offer)
   - [Command Status — offer-send command status](#command-status--offer-send-command-status)
7. [Common problems](#7-common-problems)
8. [Cron jobs — schedule](#cron-jobs--schedule)
9. [Delivery method mapping](#delivery-method-mapping)
10. [ShipX integration (Smartmage_Inpost)](#shipx-integration-smartmage_inpost)

---

## Important — before you start (dimension attributes)

By default Magento has no attributes for a product's **width, length and height**. Before publishing offers, create these attributes in the Magento catalog and then point to them under **Stores → Configuration → InPost → Offer Defaults**. If a category requires logistic attributes, these fields must be filled in — a missing required attribute causes a validation error on the InPost side and prevents the offer from being published.

### How to create dimension and weight attributes in Magento

1. Go to **Stores → Attributes → Product** and click **Add New Attribute**.
2. Create the following four attributes:

| Attribute Code | Default Label | Input Type | Note |
|----------------|---------------|------------|------|
| `inpost_width` | Width (mm) | Text Field | Value in millimetres |
| `inpost_height` | Height (mm) | Text Field | Value in millimetres |
| `inpost_length` | Length (mm) | Text Field | Value in millimetres |
| `inpost_weight` | Weight (g) | Text Field | Value in grams |

3. For each attribute set **Scope** to `Global` and **Used in Product Listing** to `Yes`.
4. Add the attributes to the **Attribute Set** you use (**Stores → Attributes → Attribute Set**).
5. Point to them under **Stores → Configuration → InPost → Offer Defaults → Product Information** in the corresponding fields (Width, Height, Length, Weight).

After this configuration the merchant fills in dimensions and weight directly on the product page in Magento — the module automatically passes those values to every new offer.

### Where to enter EAN, brand and manufacturer code on the product page

Magento has no built-in EAN or brand fields — they require dedicated attributes, just like the dimensions. Create them the same way as above (or reuse existing attributes if you have them), then point to them under **Offer Defaults → Product Information**:

| Field in Offer Defaults | What to map |
|-------------------------|-------------|
| **EAN attribute** | The Magento attribute holding the product's EAN (must be numeric) |
| **Brand attribute** | The attribute holding the product brand (e.g. `manufacturer` or a custom one) |
| **Manufacturer product number** | The attribute holding the manufacturer code / MPN |

Once mapped, the merchant fills these fields on the product page (**Catalog → Products → edit product**) in the attributes section — the module reads them automatically when creating an offer.

> **EAN and/or manufacturer code + brand.** The merchant does not have to fill both at once — a product can be listed by providing either an **EAN**, or a **manufacturer code and brand**. If the product has a numeric EAN, the module additionally uses it to auto-fill offer data from the InPost catalog (see [Productization](#productization--auto-fill-offer-data-from-the-inpost-catalog)).

---

## Cron does all the work for you

Once configured correctly, all synchronisations with InPost run automatically — categories, offer statuses, orders, price and stock changes. **The only manual steps are: configuring the connection and mapping categories and attributes** — after that, listing offers and updating them is fully automatic.

### Sync timing

| Categories | Events and statuses | New orders | Offer changes |
|------------|---------------------|------------|---------------|
| daily 02:00 | every 15 min | every 10 min | every 5 min |

---

## Flow

**1 Verify → 2 API configuration → 3 Categories → 4 Publish offer → 5 Orders**

---

## Prerequisites

- Magento 2.4.6–2.4.8 (Open Source / Commerce)
- PHP 8.1+
- Module installed and enabled
- Magento cron configured and running
- Client ID + Client Secret from InPost

---

## Module installation

The module source is available in the **[github.com/InPost-VonHalsky/InPost-vonHalsky-Magento](https://github.com/InPost-VonHalsky/InPost-vonHalsky-Magento)** repository. The recommended installation method is to add it as a Composer dependency — detailed instructions (Packagist package, SDK dependency, `setup:upgrade`) are in the repository README.

After installing, go to step [1 Verify the installation](#1-verify-the-installation) below to confirm the module is visible in the admin panel.

---

## 1 Verify the installation

After a successful installation, a new **VonHalsky** entry appears in the admin menu with the items: Category Mapping, Offers and Orders.

![Magento Admin — VonHalsky sidebar](screenshots/01-admin-sidebar.png)

> **Cron is required.** Without a working cron, no automatic synchronisations will run.

---

## 2 Connect to the InPost API

Go to the configuration page:

**Stores → Configuration → InPost → VonHalsky Configuration**

1. Enter your **Client ID** and **Client Secret** — credentials provided by InPost. Click **Save Config** before using the buttons.
2. Check the **API URLs** — by default they point to staging. In production, replace them with the correct addresses.
3. Click **"Connect"** — this starts the OAuth2 flow. After a successful connection the organization list loads automatically.
4. Click **"Test Connection"** — this verifies the token and endpoint availability. A green message = ready to work.
5. Select the **organization (Organization ID)** — if the list is empty, click **Refresh Organizations**.
6. **If the message after "Test Connection" is not positive** (a red error, no token) — check your **Client ID / Client Secret**, make sure the **API URLs** point to the correct environment (staging/production) and click **"Connect"** again. If the problem persists, see [Common problems](#7-common-problems).

![API Settings — credentials and OAuth2 connection initialisation](screenshots/02-api-settings.png)

| Field | Default value (staging) |
|-------|-------------------------|
| API URL | `https://stage-api.inpost-group.com/inpsa` |
| Authorization Service URL | `https://stage-account.inpost-group.com/oauth2/authorize` |

### Offer Defaults — recommended initial configuration

In the **Offer Defaults** section you map Magento product attributes to InPost offer fields (name, brand, EAN, dimensions, weight) and fill in the default manufacturer data required by GPSR. The more you configure here, the less manual work per offer.

![Offer Defaults — default return and complaint policy](screenshots/03-offer-defaults.png)

![Offer Defaults → Product Information — mapping offer attributes (name, brand, EAN, dimensions) and default manufacturer/GPSR data](screenshots/22-offer-defaults-product-info.png)

*The full Product Information form — attribute mapping, default return/complaint policy and the GPSR and Manufacturer Details section*

### Productization — auto-fill offer data from the InPost catalog

The **Productization** feature automatically fills offer fields with data from the InPost product catalog based on the product's EAN. It works both when creating an offer manually (Path B) and when bulk-listing from the catalog (Path A).

![Offer Defaults — Product Information with Productization enabled](screenshots/Productization.png)

*The Product Information section — Productization options and attribute-match fallback*

#### Enabling and disabling Productization

The feature is controlled by the **Enable Productization (auto-prefill from InPost catalog)** toggle:

- **Yes (default)** — on every offer creation the module queries the InPost API (`/hints`) by the product EAN and pre-fills the form fields: name, brand, model, description, dimensions. The values can be edited before sending.
- **No** — Productization is disabled. Offer fields are filled only from the Magento attribute mappings configured in Offer Defaults.

> **When to disable?** If your products have no EAN codes (own-brand or handmade products) or you don't want to use the InPost catalog — disable Productization to avoid unnecessary API calls.

#### Match attributes by name (fallback)

The **Match hint attributes by name (fallback)** toggle controls how the module matches attributes returned by `/hints` to the InPost category attributes on the offer form:

- **Yes (recommended)** — the module first tries to match an attribute by **ID**, and if that fails — by **name** (e.g. "Colour", "Type"). The `/hints` endpoint often returns attribute IDs from a different catalog space than the one linked to the selected category — the name fallback ensures values are still filled in despite this mismatch.
- **No** — the module uses ID matching only. Attributes with a different ID are skipped even if the name matches. Safer if you observe incorrect values being filled due to name collisions.

#### The offer form and Productization

When creating an offer manually (**VonHalsky → Offers → Add New Offer**), after choosing a product in the modal the full offer form opens. At that point Productization works in the background:

1. The module reads the EAN of the selected Magento product (from the attribute configured in **EAN attribute**).
2. It sends a request to the InPost API (`/hints`), which returns catalog data: name, brand, model, description, dimensions.
3. The form fields are pre-filled — you can edit them before sending.

#### Automatic category-mapping creation

If the selected product **does not yet have an InPost category mapping**, the offer form still opens. When you select an InPost category in the form and save the offer — the category mapping for the product is **created automatically**. You don't have to go to the Category Mapping panel manually beforehand — the module registers the link in the background.

> A mapping created this way is identical to one set up manually in **VonHalsky → Category Mapping** and appears immediately in the mapping panel.

#### Settings

| Field | Description |
|-------|-------------|
| **Enable Productization** | Enables/disables auto-fill from the InPost catalog — default **Yes** |
| **Match hint attributes by name (fallback)** | When attribute ID matching fails, tries matching by name — default **Yes** (recommended) |
| **EAN attribute** | The Magento attribute holding the EAN — **must be numeric**; alphanumeric values (SKU, GTIN with letters) are ignored and Productization is skipped |

> **Requirements:** the EAN must be numeric (digits only). Productization is skipped if the EAN is empty or non-numeric. The feature requires an active API connection.

### Cron Settings — verify the schedule

Check that all four cron jobs are enabled and have the correct schedule.

![Cron Settings — default schedules for all four sync jobs](screenshots/04-cron-settings.png)

### Production environment — changing API URLs

The module points to the InPost **staging** environment by default. Before going to production, replace the API addresses in the configuration.

**Stores → Configuration → InPost → VonHalsky Configuration → API Settings**

![API Settings — URL fields (staging by default)](screenshots/19-api-settings-production.png)

| Field | Staging (default) | Production |
|-------|-------------------|-----------|
| API URL | `https://stage-api.inpost-group.com/inpsa` | `https://api.inpost-group.com/inpsa` |
| Authorization Service URL | `https://stage-account.inpost-group.com/oauth2/authorize` | `https://account.inpost-group.com/oauth2/authorize` |
| User Organizations Endpoint | `https://stage-api.inpost-group.com/organizations` | `https://api.inpost-group.com/organizations` |

**Procedure for switching to production:**

1. Replace all three URLs with the production addresses from the table above.
2. Click **Save Config**.
3. Click **Connect** — starts a new OAuth2 flow for the production environment.
4. Click **Test Connection** — a green message confirms a correct connection.
5. Select the production organization from the list (it may differ from staging).

> **Note:** the OAuth2 token is bound to the environment. After changing the URLs you must go through Connect again — the old staging token does not work in production.

---

## 3 Category synchronisation and mapping

InPost has its own category tree, which the cron fetches automatically every night at 02:00. After the first cron run the categories appear in the panel — then you can map them to Magento categories.

> **The cron fetches categories automatically every night.** You don't have to do anything — after the first cron run the InPost category tree appears automatically in the Category Mapping panel.

### Category mapping — admin panel

**VonHalsky → Category Mapping**

1. **Navigate the InPost category tree** (left panel) — expand nodes to reach leaf categories — only those can be mapped.
2. **Use the category search** — type at least 2 characters in the box above the tree to find a category by name instantly (partial match, case-insensitive). Each result shows the category name and its parent path (e.g. Fashion / Clothing / Women's clothing). Click a result — the form opens automatically. Clearing the box restores the full tree.
3. **Click a leaf category** → the edit form opens — visible fields: Category Name, InPost Category ID (read-only), Parent Category, Language.
4. In the **"Magento Categories"** field select Magento categories — an N:M relationship — one InPost category can be linked to many Magento categories.
5. **Map the InPost attributes to Magento attributes** — in the InPost Attribute Mapping grid assign Magento attributes as default value sources.
6. Click **Save & Continue Edit**.

![Category Mapping — InPost tree + attribute grid](screenshots/05-category-mapping.png)

*Editing a leaf category — on the left the InPost navigation tree, on the right the list of attributes required for this category*

![Edit InPost Category — General Information](screenshots/06-edit-category.png)

*The edit form — the "Magento Categories" field awaits assignment*

![Magento Categories — selecting from the tree](screenshots/07-magento-categories.png)

*The expanded tree with the appropriate Magento category selected*

![Category + attribute grid (Colour → color, Material → material)](screenshots/08-category-attributes.png)

*A completed mapping — Magento category assigned, required attributes mapped*

#### How to map a single attribute?

In the grid click **Edit** next to the chosen InPost attribute to open the mapping form and select the corresponding Magento attribute from the list.

![InPost Attribute Mapping — Action column with an Edit link next to each attribute](screenshots/23-category-attribute-edit-link.png)

*The "Edit" link in the Action column opens the mapping form for the selected attribute*

![Edit Attribute Mapping — Colour → Color (color)](screenshots/09-attribute-mapping.png)

*The attribute mapping form — top: InPost data (read-only), bottom: Magento attribute selection*

> **No category mapping = offer validation error.** An offer without an assigned InPost category is rejected by the API. Attribute mapping is optional, but without it attribute values must be filled in manually for every offer.

---

## 4 Publishing an offer

There are two ways to create offers. **Path A (bulk)** is faster — drafts are created automatically from Magento product data.

### Path A — bulk listing from the product catalog

*The recommended method. Drafts are created automatically from Magento data.*

1. **Catalog → Products** — select the products to list — checkboxes for many products at once.
2. **Actions → "Wystaw na VonHalsky"** — from the actions dropdown. The system takes you to a confirmation page.
3. **Confirmation page** — review the warnings and click **"Create Draft Offer(s)"** — products without a category mapping are blocked. Products with warnings still get a draft. Select the correct Store / Organization.
4. **Drafts are created** → go to **VonHalsky → Offers** — each product gets a draft offer with pre-filled data (from Offer Defaults).

> **How many products can be listed at once?** The module imposes no limit of its own — it processes as many products as were selected in the grid. The practical limit comes from Magento pagination: by default the grid shows up to 200 products per page. To list more, simply repeat the action for the following pages. For very large catalogs (thousands of products) it is recommended to list in batches of a few hundred to avoid HTTP request timeouts.

![Catalog → Products — Actions → Wystaw na VonHalsky](screenshots/10-actions-wystaw.png)

*The "Wystaw na VonHalsky" item at the bottom of the Actions list*

![Wystaw na VonHalsky — Confirmation](screenshots/11-potwierdzenie.png)

*Products with a Warning still get drafts; blocked ones are skipped*

> **A Warning does not block draft creation** — you fill in the missing attribute values manually on the offer form before sending.

![VonHalsky → Offers — newly created drafts](screenshots/12-nowe-drafty.png)

*New drafts awaiting "Mark as Draft" to be unchecked*

> **Correct mapping = zero manual work.** If categories and attributes were mapped, the drafts already have complete data. Select all offers and use **Actions → Unmark as Draft** — the cron sends them to InPost automatically within 5 minutes.

> If attributes were not mapped, each offer must be opened and the missing fields filled in manually before unchecking Mark as Draft.

### Path B — creating a single offer manually

**VonHalsky → Offers → Add New Offer**

![New Offer — General section](screenshots/13-new-offer-general.png)

*The Mark as Draft toggle is on by default*

![Modal — Choose product](screenshots/14-choose-product.png)

*Search by name or SKU, select and click Choose Product*

> **How the "Mark as Draft" toggle works**
> - **On** — the offer exists only locally in Magento, it is not sent to InPost. You can edit it freely.
> - **Off** — the Sync Updated Offers cron (every 5 min) detects the change and sends the offer to the InPost API.

![New Offer — full form with InPost attributes (NOT MAPPED)](screenshots/15-new-offer-form.png)

*After selecting a product and category the InPost attributes appear — NOT MAPPED fields require manual filling*

#### What to fill in on the offer form

| Form section | What to fill in | Note |
|--------------|-----------------|------|
| General / Mark as Draft | Select the product, store and organization. The Mark as Draft toggle is on by default — turn it off when the offer is ready | |
| InPost Category | Select a leaf category from the InPost tree | Required — determines the attribute list |
| Product / InPost Attributes | Name, brand, SKU, EAN, description, dimensions (mm), weight (g), category attributes | Required fields are starred; NOT MAPPED = no mapping |
| Price & Stock | Gross price, currency, quantity, unit | Required |
| Manufacturer / GPSR | Manufacturer data (name, address, email, phone), CE, safety info | Mandatory for physical goods in the EU |
| Images | At least 1 product image | Missing images may cause a validation error |

> **Editing a product in the Magento catalog → automatic offer update.** Once an offer is sent (Mark as Draft off), every product change in Magento is automatically propagated to InPost by the cron every 5 min. You don't have to go back to the offers panel.

### Updating a published offer

A published offer is **not edited directly** — changes are made in the Magento catalog, and the module propagates them automatically to InPost.

| What to change | Where to do it | When it appears in InPost |
|----------------|----------------|---------------------------|
| **Price** | **Catalog → Products** → edit product → Price field | Every 5 min (Sync Updated Offers cron) |
| **Stock** | **Catalog → Products** → edit product → Quantity section | Every 5 min (Sync Updated Offers cron) |
| **Images** | **Catalog → Products** → edit product → **Images and Videos** tab — add, remove or reorder images | Every 5 min (Sync Updated Offers cron) |
| **Other offer attributes** | Edit directly on the offer form (**VonHalsky → Offers → edit**) — saving the form flags the offer for sync | Every 5 min (Sync Updated Offers cron) |

> The images on the InPost offer mirror the product gallery in Magento. If you want to add or remove an image — go to the product page, not the offer form. Remember that images must be served over **HTTPS** — images over HTTP are rejected by the InPost API.

### Sending an offer to InPost

| "Send" on the form | "Send Offers" bulk action | Automatically via cron |
|--------------------|---------------------------|------------------------|
| The fastest option for a single offer. Click Save, then Send. | From the offer list select several → Actions → Send Offers. | Every 5 min the cron sends offers with Mark as Draft unchecked. |

### What happens after sending?

```
DRAFT → SENT → CREATED → PUBLISHED
```

Statuses are updated automatically by the events cron every 15 minutes. If **VALIDATION ERRORS** appear — open the offer and check the *Validation Errors* field on the form. For **REJECTED** — check the *Rejection Reasons* field.

![VonHalsky → Offers — offer list](screenshots/16-lista-ofert.png)

*The offer list — the Status and Validation Status columns show the current state of each offer*

---

## 5 Receiving orders

**VonHalsky → Orders**

> **Orders appear automatically.** The cron fetches new orders from the InPost API every 10 minutes and saves them in Magento. The events cron (every 15 min) updates their statuses. No action is required from you.

![VonHalsky → Orders — order list](screenshots/17-lista-zamowien.png)

*The order list — the Sync Orders button (top-right) lets you force a sync without waiting for the cron*

### What do the columns mean?

| Column | Description |
|--------|-------------|
| Order # | The Magento order number |
| InPost Order ID | The order identifier from the InPost API |
| Magento Status | The current order status in Magento |
| InPost Event | The last event from InPost (e.g. ORDER_ACCEPTED, ORDER_SHIPPED) |
| Grand Total | The order value |
| Customer Email | The buyer's email |
| Event Date | The date of the last InPost event |

![Detail view — Order History & Events](screenshots/18-order-history.png)

*The Order History & Events section — a chronological list of InPost events for the order*

Clicking an order row opens the detail view. The InPost event history is available in the **Order History & Events** section at the bottom of the page — useful for tracking the shipment status.

---

## 6 Offer statuses — what next

| Status | Meaning | Next action |
|--------|---------|-------------|
| **DRAFT** | Local offer, not synced with the API | Fill in the fields and uncheck Mark as Draft — the cron sends it automatically |
| **SENT / CREATED** | Sent to InPost, verification in progress | Wait — the events cron (every 15 min) updates the status |
| **PUBLISHED** | Offer visible to buyers and selling | Update prices / stock in Magento — the cron (every 5 min) sends the changes automatically |
| **VALIDATION ERRORS** | The InPost API rejected the offer — data validation errors | Open the offer → Validation Errors field → fix → uncheck Mark as Draft |
| **REJECTED** | Offer rejected by InPost moderation | Open the offer → Rejection Reasons field → fix → uncheck Mark as Draft |
| **SOLD OUT** | Stock = 0 | Replenish stock in Magento — the cron updates the offer automatically |
| **CLOSED** | Offer closed manually or by InPost | Use the "Reopen" action from the offer list if you want to resume selling |

### Reopening an offer

An offer in the **CLOSED** status can be reopened without creating a new one — both individually and in bulk.

**Single offer:**
1. Go to **VonHalsky → Offers** and open a CLOSED offer.
2. Click the **"Reopen"** button in the top-right corner of the form.
3. The request is sent to the InPost API. The confirmation includes a **Command ID** — meaning the operation is asynchronous.
4. The events cron (every 15 min) picks up the status change and updates the offer in Magento — after a while the status changes to **PUBLISHED** (if the offer passed InPost validation).

**Bulk reopen:**
1. In the offer list (**VonHalsky → Offers**) select the checkboxes next to CLOSED offers.
2. From the **Actions** list choose **"Reopen Offers"**.
3. The system processes each selected offer and shows a summary with the number of requests sent.

> **Reopen conditions:** the action works only on offers with the CLOSED status and an assigned InPost Offer ID (the offer must have been sent to the API earlier). Attempting to reopen an offer in a different status results in an error message.

> **Required ACL permission:** `Inpost_VonHalsky::reopen` — if the Reopen button is not visible, check the admin user's roles.

> **Price and stock updates are fully automatic.** Just change the product's price or quantity in Magento. The Sync Updated Offers cron (every 5 minutes) detects the changes and sends them to the InPost API without any action from you.

### Command Status — offer-send command status

The offer list (**VonHalsky → Offers**) shows a **Command Status** column. It appears after an offer is sent to the InPost API and reflects the state of the asynchronous offer-creation command:

| Command Status | Meaning |
|----------------|---------|
| **PENDING** | The command was sent — InPost is still processing it |
| **SUCCESS** | InPost confirmed the offer was created — the offer status updates automatically (e.g. CREATED, PUBLISHED) |
| **FAILURE** | InPost rejected the command — the offer was **not created** on the InPost side |

#### What does FAILURE mean?

FAILURE means InPost received the request but **could not process it correctly** — the offer was not created in the InPost system. It is not a network error nor a Magento problem. The cause lies on the platform side or in the offer data.

**Most common causes:**
- Product images are not available over **HTTPS** — InPost rejects images served over HTTP.
- Offer attribute values (name, description, parameters) **exceed the InPost field length limits**.

#### Automatic retries

The **SyncPendingCommands** cron (every 3 minutes) monitors offers with Command Status PENDING. When it detects a FAILURE:

1. It clears the assigned InPost offer ID (the offer doesn't exist — no ID to keep).
2. It increments the attempt counter by 1.
3. It re-sends the offer-creation command to the API.

The cycle repeats automatically up to **3 times** (the default, configurable in **Stores → Configuration → InPost → Cron Settings → Create Command Max Retries**).

#### The ERROR_NOT_CREATED status

If after 3 failed attempts the offer still is not created, the module **stops further attempts** and changes the offer status to:

> **Error — Offer Not Created**

The offer remains in Magento with this status. It is not deleted — it requires manual intervention:

1. Identify the cause (check the `var/log/inpost_debug.log` log).
2. Fix the data: switch image URLs to HTTPS or shorten overly long attribute values.
3. Open the offer in the panel (**VonHalsky → Offers → Edit Offer**), turn **Mark as Draft off** (uncheck it) and save — the cron re-sends the offer.

---

## 7 Common problems

| Problem | Solution |
|---------|----------|
| "No valid access token" / no connection | Stores → Configuration → InPost → check Client ID / Secret → click Connect again |
| No categories in the offer form | Wait for the nightly categories cron (02:00) or contact your server admin |
| Offers / orders don't appear or don't update | Check with your admin that the Magento cron is configured and running correctly |
| Offer with a VALIDATION ERRORS status | VonHalsky → Offers → Edit Offer → Validation Errors field on the offer form |
| VonHalsky admin menu not visible | Check the user's ACL permissions: `Inpost_VonHalsky::root` |
| Configuration changes don't take effect | System → Cache Management → Flush Magento Cache |

### Module logs

| Log | Contents |
|-----|----------|
| `var/log/inpost_debug.log` | Detailed module log (enable Extended Logs in the configuration) |
| `var/log/system.log` | Magento logs |
| `var/log/exception.log` | Magento exceptions |

---

## Cron jobs — schedule

You configure the schedules in: **Stores → Configuration → InPost → VonHalsky Configuration → Cron Settings**

| Job | Schedule | What it does |
|-----|----------|--------------|
| `inpost_vonhalsky_sync_categories` | Daily 02:00 | Fetches the category and attribute tree from the InPost API |
| `inpost_vonhalsky_sync_events` | Every 15 minutes | Updates offer and order statuses based on API events |
| `inpost_vonhalsky_sync_orders` | Every 10 minutes | Fetches new orders from InPost and saves them in Magento |
| `inpost_vonhalsky_sync_updated_offers` | Every 5 minutes | Sends locally changed offers (prices, stock) to the InPost API |

---

## Delivery method mapping

When an order with the ACCEPTED status arrives in Magento, the module must assign it a shipping method. By default it uses **Flat Rate** — the **Delivery Method Mapping** section lets you route parcel-locker and courier orders to the correct methods.

**Stores → Configuration → InPost → VonHalsky Configuration → Delivery Method Mapping**

![Delivery Method Mapping — mapping APM and Courier to Magento methods](screenshots/20-delivery-method-mapping.png)

| Field | Description |
|-------|-------------|
| **Shipping Method for APM (Parcel Locker)** | The Magento method for InPost parcel-locker orders |
| **Shipping Method for Courier** | The Magento method for InPost courier orders |
| **Fallback Shipping Method** | The method used when the delivery type is unknown |
| **Auto-create InPost Shipment (ShipX)** | Automatically create a ShipX shipment after an order is accepted (requires the Smartmage_Inpost module) |

> **How does the mapping work?** The InPost API returns a delivery type of `APM` (parcel locker) or `COURIER` (courier). The module reads it and assigns the shipping method configured in the corresponding field. For a parcel locker it additionally stores the point identifier (Locker ID) in the Magento order.

---

## ShipX integration (Smartmage_Inpost)

The module **optionally** integrates with `Smartmage_Inpost` — a module for handling InPost ShipX shipments. The integration is a **soft dependency** — VonHalsky compiles and runs without Smartmage, and ShipX turns on automatically when the module is installed.

### How it works

1. An order with the ACCEPTED status arrives from InPost to Magento (cron, every 10 min).
2. The module creates a Magento order with the shipping method from the mapping.
3. If the shipping method is a Smartmage carrier (`inpostlocker_*` or `inpostcourier_*`) **and** the **Auto-create InPost Shipment** option is enabled → the module calls `Smartmage\Inpost\Model\ApiShipx\Service\Shipment\MassCreate` and creates the ShipX shipment automatically.
4. A ShipX error **does not roll back** order creation — it is logged and the order remains in Magento.

### ShipX configuration

1. Install the `Smartmage_Inpost` module in Magento.
2. In **Delivery Method Mapping** select the Smartmage methods (`inpostlocker_standard`, `inpostcourier_standard`) for APM and Courier.
3. Enable **Auto-create InPost Shipment (ShipX)** → `Yes`.
4. Click **Save Config**.

> **Fallback without Smartmage:** if the Smartmage module is not installed or the shipping method is not an InPost carrier, ShipX is not created — the order gets Flat Rate or another method configured as the fallback. No order is lost.

### Parcel locker identifier (Locker ID)

For orders delivered to a parcel locker (APM), the module automatically reads the pickup-point identifier (e.g. `KRA010`) from the InPost API and stores it in the Magento order as `inpost_locker_id`. Smartmage uses this field to generate the label with the correct pickup point.
