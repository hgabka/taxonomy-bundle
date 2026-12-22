# hgabka/taxonomy-bundle

Taxonómiák és termek (kategóriák, címkék), amelyekre **egy entitás bármelyik mezője** hivatkozhat. A hozzárendelés egysége a mező, nem az entitás: egy entitásnak annyi term-mezője lehet, amennyi kell, akár ugyanabból a taxonómiából is (pl. `mainCategory` és `relatedCategories`).

> Állapot: készül. Jelenleg az 1. lépés kész (bundle váz, konfig, `TaxonomyRegistry`). A terv: `~/.claude/plans/taxonomy-bundle.md`.

## Telepítés

```bash
composer require hgabka/taxonomy-bundle
```

A bundle a `config/bundles.php`-ba kerül (`Hgabka\TaxonomyBundle\HgabkaTaxonomyBundle`).

## Konfiguráció

A taxonómiák a konfigból jönnek (a szerkesztő nem hoz létre taxonómiát, a mezők a code-ra hivatkoznak):

```yaml
hgabka_taxonomy:
    editor_role: ROLE_TAXONOMY_ADMIN     # a termek szerkesztése az adminban
    creator_role: ROLE_TAXONOMY_ADMIN    # termin létrehozása
    taxonomies:
        blog_topic:    { name: 'taxonomy.blog_topic', max_depth: 1, allow_create: true, icon: 'fa fa-tag' }
        blog_category: { name: 'taxonomy.blog_category', max_depth: ~ }   # ~ = korlátlan mélység
        blog_section:  { name: 'taxonomy.blog_section', max_depth: 2 }
```

| Kulcs | Jelentés |
| --- | --- |
| `name` | a név fordítási kulcsa (alapértelmezés: `taxonomy.<code>`) |
| `max_depth` | a fa szintjeinek száma: `1` lapos lista (alapértelmezés), `2` két szint, `~` (null) korlátlan |
| `allow_create` | a mezők alapértelmezése: létrehozhat-e a szerkesztő új terminet menet közben |
| `icon` | az ikon CSS osztályai a menüben és a fában; alapból lapos: `fa fa-tags`, többszintű: `fa fa-sitemap` |
| `role` | a taxonómia termjeinek szerkesztéséhez szükséges szerep (alapértelmezés: `editor_role`) |

A code kisbetűvel kezdődik, kisbetűt, számot és aláhúzást tartalmaz.

A kódban a `Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry` adja a definíciókat (`get`, `has`, `all`, `codes`), ismeretlen code-ra `UnknownTaxonomyException`-t dob.

## Fejlesztés

```bash
ddev start
ddev composer install
ddev exec vendor/bin/phpunit
ddev exec vendor/bin/phpstan analyse
```
