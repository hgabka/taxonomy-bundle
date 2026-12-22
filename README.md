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
| `role` | egy szerep, amely az admin szerepei mellett kell a taxonómia termjeihez; alapból nincs, elég az admin szerepe |

A code kisbetűvel kezdődik, kisbetűt, számot és aláhúzást tartalmaz.

A kódban a `Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry` adja a definíciókat (`get`, `has`, `all`, `codes`), ismeretlen code-ra `UnknownTaxonomyException`-t dob.

## Termek

A termek a `hg_taxonomy_term` és a `hg_taxonomy_term_translation` táblában vannak, taxonómiánként egy fában (a rejtett gyökér-termin alatt, a legfelső látható szint a `level 1`). A bundle a Doctrine mappinget magától regisztrálja, a migrációt a projekt készíti (`doctrine:migrations:diff`). A projektben kell a Gedmo tree és a `hgabka/doctrine-translatable-bundle` listenere (a többi hgabka bundle-hez hasonlóan).

- Egy termin egy nyelven akkor létezik, ha van abban a nyelvben címe. Nincs fallback az alapnyelvre.
- Az offline termin, a teljes részfájával együtt, mintha nem lenne: a webes lekérdezések a `TermRepository::onlyVisible()`-n mennek át.
- A slug nyelvenként van, taxonómián és nyelven belül egyedi (`TermSlugger`, ütközésnél `-2`, `-3`). Mentéskor (flush) a `TermSlugListener` automatikusan létrehozza a hiányzó slugot minden olyan nyelvre, ahol van cím, bármilyen úton jött létre a termin (admin, kód, import). A meglévő slug sosem változik, a cím módosítása sem írja át.
- `TermRepository`: `getRoot`, `getOrCreateRoot`, `findByTaxonomy`, `getTree`, `findOneBySlug`, `getSubtreeIds`, `getAncestors`.

## Term mezők: `#[TermField]`

Az entitás mezője sima Doctrine reláció a `Term`-re (`ManyToOne` egy termhez, `ManyToMany` többhöz), a `#[TermField]` attribútum mondja meg, melyik taxonómiából válogat, és ez egyben Symfony validációs constraint is:

```php
#[ORM\ManyToOne(targetEntity: Term::class)]
#[TermField(taxonomy: 'blog_category')]
private ?Term $mainCategory = null;

/** @var Collection<int, Term> */
#[ORM\ManyToMany(targetEntity: Term::class)]
#[TermField(taxonomy: 'blog_topic', max: 5, allowCreate: true)]
private Collection $topics;
```

| Paraméter | Jelentés |
| --- | --- |
| `taxonomy` | a taxonómia code-ja (kötelező) |
| `max` | legfeljebb ennyi termin (csak többértékű mezőn; alapból korlátlan) |
| `allowCreate` | létrehozhat-e új terminet a szerkesztő; `null`: a taxonómia beállítása |
| `onlyLeaves` | csak alkategória nélküli termin választható (alapértelmezés `false`) |

A validáció mindenhol lefut, ahol a Symfony validátor: a termin a taxonómiába tartozik, nem több a `max`-nál, `onlyLeaves` esetén levél, és nem a rejtett gyökér. Az üzenetek fordítási kulcsok (`hg_taxonomy.validation.*`, `validators` domain, hu és en).

A `TermFieldMetadataProvider` adja a mezők leírását (`getFields`, `getField`, `all`; a `TermFieldDescriptor` tudja, egy- vagy többértékű-e). A `TermFieldCacheWarmer` a cache melegítésekor (deploy: `cache:clear`) ellenőrzi az összes entitást: ismeretlen taxonómia code, nem `Term`-re mutató vagy nem asszociáció mezőn lévő attribútum leállítja a deployt.

### A mező egy másik Sonata admin formján

Ha egy entitás (pl. egy blogbejegyzés) saját adminján kell a term mező, a `TermFieldFormHelper` a `#[TermField]`-ből beállítja a `TermType`-ot (taxonómia, egy- vagy többértékű, `max`, `only_leaves`), így semmit nem kell kétszer megadni:

```php
use Hgabka\TaxonomyBundle\Form\TermFieldFormHelper;

final class PostAdmin extends AbstractAdmin
{
    public function __construct(private readonly TermFieldFormHelper $termFields)
    {
        parent::__construct();
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $this->termFields->add($form, 'topics');                      // a #[TermField] beállításaival
        $this->termFields->add($form, 'mainCategory', ['required' => true, 'label' => 'Fő kategória']);
    }
}
```

A második paraméter az entitás property-je, a harmadik felülírja a beállításokat. A `required` alapból `false`: azt, hogy kötelező-e kitölteni, az entitás saját validációja mondja meg. A helper az admin entitásának osztályából találja meg a mezőt, ezért egy olyan property-re, amelyen nincs `#[TermField]`, kivételt dob.

## A term választó: `TermType`

Egy form mező, amely egy taxonómia termjeiből választ (egyet vagy többet):

```php
$builder->add('topics', TermType::class, ['taxonomy' => 'blog_topic', 'multiple' => true, 'max' => 5]);
```

| Opció | Jelentés |
| --- | --- |
| `taxonomy` | a taxonómia code-ja (kötelező, ismeretlen code kivételt dob) |
| `multiple` | több termin (a mező `ManyToMany`) |
| `max` | legfeljebb ennyi termin, csak `multiple` mellett; a Select2 és a validátor is érvényesíti |
| `only_leaves` | az alkategóriás termek le vannak tiltva (alapértelmezés `false`) |

A lista a taxonómia termjeit adja fa sorrendben, a szinteket kötőjellel behúzva; az offline termek ott vannak, `(offline)` jelöléssel (a mező nyelvfüggetlen, a szűrés a megjelenítésnél történik). Üres taxonómiánál a mező súgója jelzi.

A Select2-t a Sonata admin maga csinálja a select-ből, a bundle-nek nincs saját JavaScriptje: a `max` és a törölhetőség a Sonata `data-sonata-select2-*` attribútumain megy, ezért egy sima Sonata admin bármelyik form oldalán működik, nem kell hozzá `assets:install`.

## Admin és jogosultság

A termek szerkesztője egy Sonata admin (`TermAdmin`), fa nézettel az utils-bundle `NestedTreeAdmin`-ja alapján. Egy taxonómia oldala a `taxonomy` paraméterrel nyílik (`...?taxonomy=blog_topic`): a controller megkeresi a taxonómia rejtett gyökerét, ha nincs és a felhasználó létrehozhat, létrehozza, és átirányít a fa nézetre. Jog nélkül, ha a taxonómiának még nincs termine, egy üzenetet ír ki.

A jogosultságot az admin szokásos Sonata szerepei adják (`ROLE_HG_TAXONOMY_ADMIN_TERM_LIST`, `_EDIT`, `_CREATE`, `_DELETE`, `_ALL`, a `ROLE_SUPER_ADMIN`-t a Sonata kezeli): ezek döntik el, hogy valaki szerkeszthet-e, létrehozhat-e termeket. A taxonómia `role` kulcsa egy *további* feltétel: ha a taxonómiának van `role`-ja, a felhasználónak azzal is rendelkeznie kell ahhoz, hogy a taxonómiát lássa a menüben és szerkessze (így valaki szerkesztheti a `blog` taxonómiát, a `categories`-t nem). A `ROLE_SUPER_ADMIN` mindent szabad. A feltételt a `TermAccessListener` tartja minden akciónál (az érintett termek, a szülő, az átmozgatottak és a `taxonomy` paraméter taxonómiája alapján), a menü a `TaxonomyAccess::accessible()`-t használja.

**Menü és dashboard:** az oldalsó Sonata menüben a `hg_taxonomy.group` csoportba az `AdminMenuListener` a felhasználó taxonómiáit teszi (az admin `list` joga és a taxonómia `role`-ja szerint szűrve, a taxonómia ikonjával és nevével, az aktuális taxonómia kiemelve), a csoport eredeti, taxonómia nélküli eleme helyett. A dashboard kártya gombjai is a taxonómiák (a `TermAdmin::configureDashboardActions()`), az alap "új" és "lista" gomb nélkül. A csoport címe a `hg_taxonomy.group` fordítási kulcs.

**A fa nézet:** a fa gyökércsomópontja a taxonómia (neve és ikonja, nem mozgatható), alatta a termek: levél `fa fa-tag`, alkategóriás `fa fa-folder-o`, offline (vagy offline szülő alatti) `fa fa-chain-broken` ikonnal, a címek az szerkesztő nyelvén (ha nincs, az első elérhető). Ehhez az utils-bundle 8.17.1-es `getTreeIcon()` hookja kell. A `TermRepository::getHierarchy()` egy lekérdezéssel hozzáteszi a csomópontokhoz a címeket (`titles`) és a `hidden` jelzőt.

**Mélység:** a `#[TermDepth]` constraint a `Term`-en (és a `TermDepthRule`) szerveroldalon őrzi, hogy a termin szülője ugyanabból a taxonómiából való, nem a termin saját részfájában van, és a termin a leszármazottaival együtt nem megy mélyebbre, mint a taxonómia `max_depth`-je. Az átmozgatást (`reorderAction`) is ellenőrzi: szabálytalan mozgatásra `422` és hibaüzenet, az utils-bundle 8.17.2-től a fa-szerkesztő ezt kiírja és újratölti a fát (előtte a csomópont a felületen odébb maradt, amíg az oldalt újra nem töltötték).

**A termin szerkesztő formja:** a `TermAdmin` formján a cím és a slug nyelvenként, fülekkel (a2lix `TranslationsType`; egy nyelvnél nincs fül, ezt az utils-bundle widgetje adja), az `online` jelző, és többszintű taxonómiánál a szülő (`TermParentType`: ugyanabból a taxonómiából, a termin és a leszármazottai nélkül, a legfelső szint a gyökér, és csak olyan szülő, amely mellett a termin részfástul a `max_depth`-en belül marad). Az "új alá tartozó termin" ablakban a szülő mező nincs, a szülő a megnyitott termin. Lapos taxonómiánál a termin a gyökér alá kerül. A gyökér szerkesztő formján csak a taxonómia neve látszik.

Validáció: legalább egy nyelven cím kell (`#[TermTitled]`), a slug kisbetű, szám és kötőjel (`^[a-z0-9]+(-[a-z0-9]+)*$`), és taxonómián és nyelven belül egyedi (`#[UniqueTermSlug]`, a hiba az adott nyelv slug mezőjén jelenik meg). Üres slugot a `TermSlugListener` generál mentéskor.

**Törlés:** a törölt termin gyerekei nem vesznek el: a Sonata admin az entitás-kezelővel töröl, és a szülő oszlop adatbázis-kulcsa a teljes részfát elvinné, ezért a `TermController::preDelete()` előbb a `TermRepository::liftChildren()`-nel a törölt termin helyére (a szülője alá) emeli a gyerekeket. A fordítások az adatbázis kulcs `ON DELETE CASCADE`-jével mennek.

A `TermType` választó erre nem vonatkozik: aki egy entitást szerkeszthet, az bármelyik taxonómia termjét kiválaszthatja.

## Fejlesztés

```bash
ddev start
ddev composer install
ddev exec vendor/bin/phpunit
ddev exec vendor/bin/phpstan analyse
```
