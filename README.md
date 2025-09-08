# Glossary Tooltip (Drupal 9/10)

A custom module that adds accessible hover tooltips to words that match
taxonomy terms from the **glossary** vocabulary. When a term’s description is
longer than a threshold, the tooltip includes an inline **Read more** link to
the term page.

## Features
- Drupal `@Filter` that replaces **only text nodes** (it won’t break HTML).
- Accessible markup (ARIA, `tabindex`, keyboard support via `:focus-within`).
- **Multilingual** by design: uses `getTranslationFromContext()` so the tooltip
  text follows the active language (e.g., `/es` vs `/en`).
- Adds taxonomy **cache tags** so tooltip text updates without manual cache
  clears.
- Modern, lightweight CSS (gradient, arrow, animation) in `css/glossary.css`.

## Directory structure
```
glossary_tooltip/
├─ css/
│  └─ glossary.css
├─ src/
│  └─ Plugin/
│     └─ Filter/
│        └─ GlossaryTooltipFilter.php
├─ glossary_tooltip.info.yml
└─ glossary_tooltip.libraries.yml
```

## Compatibility
- Drupal **9.x** or **10.x**
- PHP **8.0+**
- Works with core Taxonomy and Filter modules.
- Drush is recommended for faster setup but not strictly required.

## Installation & Setup

1) **Copy the module**
```
web/modules/custom/glossary_tooltip
```

2) **Enable module (and core deps)**
```bash
drush en filter taxonomy -y
drush en glossary_tooltip -y
drush cr
```

3) **Create/verify the “glossary” vocabulary**  
UI: `Structure → Taxonomy`  
URL: `/admin/structure/taxonomy`  
- Create a vocabulary named **glossary** (machine name `glossary`), if missing.
- Add terms such as **API** and **SDK** with a **Description**.

> The filter will use the first non-empty field in this order:
> 1) `field_glossary_description`
> 2) `field_description`
> 3) base field `description`  
> You can stick with the built-in **Description** field; no extra fields required.

4) **Enable the filter in your text format**  
UI: `Configuration → Content authoring → Text formats and editors`  
URL: `/admin/config/content/formats`  
- Open the format used by your node body (e.g., **Basic HTML**).  
- **Enable** “Glossary Tooltip”.  
- Ensure it is listed **after** *Limit allowed HTML tags and correct faulty HTML*.  
Save.

5) **Clear caches**
```bash
drush cr
```

## Optional: Multilingual setup

- Enable language modules (if not already):  
  `Extend → Core` → **Language**, **Content Translation**, **Configuration Translation**  
  (UI) `/admin/modules`

- Add languages:  
  UI: `/admin/config/regional/language` → **Add language** (e.g., Spanish, English).  
  Make **Spanish** default if it’s your primary language.

- URL negotiation (prefixes `/es`, `/en`):  
  UI: `/admin/config/regional/language/detection` → Enable **URL** with **Path prefix**.

- Make **Glossary** terms translatable and mark description fields as translatable:  
  UI: `/admin/config/regional/content-language` → **Taxonomy term** → enable **Glossary** and its description fields.

- Translate your glossary terms (and optionally your node content).  
  Term translation URL pattern: `/taxonomy/term/TID/translations`

## Usage
- Write a node that contains words matching **glossary** terms (e.g., “API”, “SDK”).  
- Hover/focus shows the tooltip; if the description length exceeds the threshold,
  you’ll see **Read more** inside the tooltip bubble.

## Theming / Configuration
- **Read more threshold**: constant `READ_MORE_THRESHOLD` in  
  `src/Plugin/Filter/GlossaryTooltipFilter.php`.
- **Look & feel**: `css/glossary.css` (gradient, arrow, shadow, animation).  
  Swap the gradient to your brand palette if needed.

## Production checklist
- Enable **Aggregate CSS**:  
  UI: `/admin/config/development/performance` → check “Aggregate CSS” → **Clear all caches**.  
- Re-test the tooltip (hover + keyboard) on a real node page.

## QA checklist
- [ ] Tooltip appears on hover **and** keyboard focus.  
- [ ] “Read more” is clickable **inside** the bubble (tooltip doesn’t dismiss prematurely).  
- [ ] In `/es/...` vs `/en/...` the tooltip text changes with the language.  
- [ ] Editing a term description updates the tooltip without manual `drush cr`.  
- [ ] With CSS aggregation enabled, behavior and styles remain correct.

## Troubleshooting
- **Span rendered but empty tooltip** (`data-desc=""`): ensure your term has a non-empty Description and the filter is enabled in the active text format **after** the HTML filter.  
- **CSS not applied**: confirm `glossary_tooltip.libraries.yml` exists and `css/glossary.css` is present; clear caches.  
- **Multilingual text not switching**: confirm the glossary vocabulary and its fields are marked as translatable and that term translations exist.
