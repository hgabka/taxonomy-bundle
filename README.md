# hgabka/taxonomy-bundle

Taxonómiák és termek (kategóriák, címkék), amelyekre **egy entitás bármelyik mezője** hivatkozhat. A hozzárendelés egysége a mező, nem az entitás: egy entitásnak annyi term-mezője lehet, amennyi kell, akár ugyanabból a taxonómiából is (pl. `mainCategory` és `relatedCategories`).

> Állapot: készül. Kész: bundle váz, konfig, `TaxonomyRegistry`, a `Term` entitás (+ fordítások), `TermRepository`, `TermSlugger`. A terv: `~/.claude/plans/taxonomy-bundle.md`.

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

## Termek

A termek a `hg_taxonomy_term` és a `hg_taxonomy_term_translation` táblában vannak, taxonómiánként egy fában (a rejtett gyökér-termin alatt, a legfelső látható szint a `level 1`). A bundle a Doctrine mappinget magától regisztrálja, a migrációt a projekt készíti (`doctrine:migrations:diff`). A projektben kell a Gedmo tree és a `hgabka/doctrine-translatable-bundle` listenere (a többi hgabka bundle-hez hasonlóan).

- Egy termin egy nyelven akkor létezik, ha van abban a nyelvben címe. Nincs fallback az alapnyelvre.
- Az offline termin, a teljes részfájával együtt, mintha nem lenne: a webes lekérdezések a `TermRepository::onlyVisible()`-n mennek át.
- A slug nyelvenként van, taxonómián és nyelven belül egyedi (`TermSlugger`, ütközésnél `-2`, `-3`). Mentéskor (flush) a `TermSlugListener` automatikusan létrehozza a hiányzó slugot minden olyan nyelvre, ahol van cím, bármilyen úton jött létre a termin (admin, kód, import). A meglévő slug sosem változik, a cím módosítása sem írja át.
- `TermRepository`: `getRoot`, `getOrCreateRoot`, `findByTaxonomy`, `getTree`, `findOneBySlug`, `getSubtreeIds`, `getAncestors`.

## Fejlesztés

```bash
ddev start
ddev composer install
ddev exec vendor/bin/phpunit
ddev exec vendor/bin/phpstan analyse
```
