# Requirements & Setup (CLI First)

This document lists the **minimum environment** and **setup commands** to run
the module and reproduce its behavior on a clean Drupal.

## 0) Prerequisites
- PHP **8.0+** with extensions: `dom`, `mbstring`, `json`
- Composer **2.x**
- A database (MySQL/MariaDB or PostgreSQL)
- Drush **10/11** (recommended)

Install Drush into the project (if missing):
```bash
composer require drush/drush --dev
```

## 1) Create a Drupal project (from scratch)
```bash
# Create project
composer create-project drupal/recommended-project drupal9-glossary
cd drupal9-glossary

# Install the site (adjust DB credentials)
# Example for MySQL/MariaDB:
vendor/bin/drush si standard -y   --account-name=admin --account-pass=admin   --db-url=mysql://USER:PASS@127.0.0.1:3306/DBNAME
```

> If you already have a running Drupal 9/10 site, skip to step 2.

## 2) Place the module
Copy the module folder to:
```
web/modules/custom/glossary_tooltip
```

## 3) Enable required modules and the custom module
```bash
# Core dependencies for the filter and glossary
drush en filter taxonomy -y

# Optional but recommended for multilingual
drush en language content_translation config_translation -y

# The custom module
drush en glossary_tooltip -y

# Clear caches
drush cr
```

## 4) Create the "glossary" vocabulary and terms (UI)
- Go to `Structure → Taxonomy` → create the **glossary** vocabulary  
  URL: `/admin/structure/taxonomy`
- Add terms like **API** and **SDK** with a **Description** value.

*(The filter will pick the first non-empty field among `field_glossary_description`,
`field_description`, or the base field `description`. Using the base **Description**
field is sufficient.)*

## 5) Enable the filter in the text format (UI)
- Go to `Configuration → Content authoring → Text formats and editors`  
  URL: `/admin/config/content/formats`
- Open the format used by your node body (e.g., **Basic HTML**)
  - **Enable** “Glossary Tooltip”
  - Place it **after** the “Limit allowed HTML tags and correct faulty HTML” filter
- Save and **clear caches** if prompted.

## 6) Optional multilingual setup
*(UI-driven; Drush is only partial here)*
- Add languages: `/admin/config/regional/language` → **Add language** (e.g., Spanish, English).  
  Set your default (e.g., Spanish).
- URL detection with path prefixes:  
  `/admin/config/regional/language/detection` → enable **URL** with **Path prefix** (`/es`, `/en`).
- Make the **Glossary** vocabulary and description fields **translatable**:  
  `/admin/config/regional/content-language` → **Taxonomy term** → enable **Glossary** and tick its description fields.
- Translate terms at `/taxonomy/term/TID/translations` (and optionally translate the test node).

## 7) Quick verification
- Create/edit a node containing words that match glossary terms.
- Hover/focus should show a tooltip; if the description is long, the bubble
  includes an inline **Read more** link.
- With `/es` and `/en` prefixes configured, the tooltip text should reflect the
  active language.

## 8) Production tip
- Enable **Aggregate CSS**: `/admin/config/development/performance`  
  Then:
  ```bash
  drush cr
  ```
