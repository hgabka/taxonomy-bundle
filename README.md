# hgabka/taxonomy-bundle

Taxonómiák és elemek (kategóriák, címkék), amelyekre **egy entitás bármelyik mezője** hivatkozhat. A hozzárendelés egysége a mező, nem az entitás: egy entitásnak annyi elem-mezője lehet, amennyi kell, akár ugyanabból a taxonómiából is (pl. `mainCategory` és `relatedCategories`).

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
| `allow_create` | a mezők alapértelmezése: létrehozhat-e a szerkesztő új elemet menet közben |
| `icon` | az ikon CSS osztályai a menüben és a fában; alapból lapos: `fa fa-tags`, többszintű: `fa fa-sitemap` |
| `role` | egy szerep, amely az admin szerepei mellett kell a taxonómia termjeihez; alapból nincs, elég az admin szerepe |

A code kisbetűvel kezdődik, kisbetűt, számot és aláhúzást tartalmaz.

Az admin megjelenése:

```yaml
hgabka_taxonomy:
    admin:
        tree_usage_count: true   # az elem neve mellett a használatok száma a fában ("Haj (12)"); false: nem látszik, és nem számol
```

A kódban a `Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry` adja a definíciókat (`get`, `has`, `all`, `codes`), ismeretlen code-ra `UnknownTaxonomyException`-t dob.

## Elemek

Az elemek a `hg_taxonomy_term` és a `hg_taxonomy_term_translation` táblában vannak, taxonómiánként egy fában (a rejtett gyökér-elem alatt, a legfelső látható szint a `level 1`). A bundle a Doctrine mappinget magától regisztrálja, a migrációt a projekt készíti (`doctrine:migrations:diff`). A projektben kell a Gedmo tree és a `hgabka/doctrine-translatable-bundle` listenere (a többi hgabka bundle-hez hasonlóan).

- Egy elem egy nyelven akkor létezik, ha van abban a nyelvben címe. Nincs fallback az alapnyelvre.
- Az offline elem, a teljes részfájával együtt, mintha nem lenne: a webes lekérdezések a `TermRepository::onlyVisible()`-n mennek át.
- A slug nyelvenként van, taxonómián és nyelven belül egyedi (`TermSlugger`, ütközésnél `-2`, `-3`). Mentéskor (flush) a `TermSlugListener` automatikusan létrehozza a hiányzó slugot minden olyan nyelvre, ahol van cím, bármilyen úton jött létre az elem (admin, kód, import). A meglévő slug sosem változik, a cím módosítása sem írja át.
- `TermRepository`: `getRoot`, `getOrCreateRoot`, `findByTaxonomy`, `getTree`, `findOneBySlug`, `getSubtreeIds`, `getAncestors`.

## Elem mezők: `#[TermField]`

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
| `max` | legfeljebb ennyi elem (csak többértékű mezőn; alapból korlátlan) |
| `allowCreate` | létrehozhat-e új elemet a szerkesztő; `null`: a taxonómia beállítása |
| `onlyLeaves` | csak alkategória nélküli elem választható (alapértelmezés `false`) |

A validáció mindenhol lefut, ahol a Symfony validátor: az elem a taxonómiába tartozik, nem több a `max`-nál, `onlyLeaves` esetén levél, és nem a rejtett gyökér. Az üzenetek fordítási kulcsok (`hg_taxonomy.validation.*`, `validators` domain, hu és en).

A `TermFieldMetadataProvider` adja a mezők leírását (`getFields`, `getField`, `all`; a `TermFieldDescriptor` tudja, egy- vagy többértékű-e). A `TermFieldCacheWarmer` a cache melegítésekor (deploy: `cache:clear`) ellenőrzi az összes entitást: ismeretlen taxonómia code, nem `Term`-re mutató vagy nem asszociáció mezőn lévő attribútum leállítja a deployt.

### Új elem beírása a mezőbe (`allow_create`)

Ha a mező (vagy a taxonómia) engedi (`#[TermField(allowCreate: true)]`, illetve a taxonómia `allow_create: true` konfigja), a szerkesztő a hozzárendelő mezőbe egy még nem létező címkét is beírhat: a Sonata Select2 `tags` módja (`data-sonata-select2-allow-tags`) ezt engedi, a mentéskor pedig új elem jön létre. A fa szerkesztőt ez nem érinti, ott a szokásos `create` jog és a mélység-szabály dönt.

- Az új elem a taxonómia legfelső szintjére kerül (a gyökér alá), a kérés nyelvén kap címet (ha a nyelv nincs a projektben, az első nyelven), a slugot mentéskor kapja.
- Ha a beírt cím már van a taxonómiában (kis-nagybetűtől és ékezettől függetlenül, bármelyik nyelven), a meglévő elemet használja, másolat nem készül. Ugyanaz a cím kétszer is egy elemet ad.
- Az új elem a form mentésekor kerül az adatbázisba az entitással együtt. Ha a formot elutasítják (pl. túl sok elem), nem jön létre semmi.
- A cím tartalmazzon betűt vagy számot, és legfeljebb 255 karakter legyen.
- A mezők kinyitott értékei `t:<id>` alakúak, így egy beírt cím (pl. egy szám) sosem téveszthető össze egy elem azonosítójával.
- Csak akkor kapcsol be, ha a felhasználónak megvan az admin `create` joga és a taxonómia `role`-ja (a `TermFieldFormHelper` ezt dönti el). Többszintű taxonómiánál csak a legfelső szintre hozhat létre, ezért ott alapból ki van kapcsolva.

### A mező egy másik Sonata admin formján

Ha egy entitás (pl. egy blogbejegyzés) saját adminján kell az elem mező, a `TermFieldFormHelper` a `#[TermField]`-ből beállítja a `TermType`-ot (taxonómia, egy- vagy többértékű, `max`, `only_leaves`), így semmit nem kell kétszer megadni:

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

### Példa: két mező ugyanabból a taxonómiából

A hozzárendelés mezőhöz kötött, nem a taxonómiához: egy entitásnak annyi elem mezője lehet, amennyi kell, akár ugyanabból a taxonómiából is. Egy cikknek lehet egy fő kategóriája és legfeljebb három kapcsolódó kategóriája, mindkettő a `categories` taxonómiából:

```php
#[ORM\Entity]
class Article
{
    #[ORM\ManyToOne(targetEntity: Term::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[TermField(taxonomy: 'categories')]
    private ?Term $mainCategory = null;

    /** @var Collection<int, Term> */
    #[ORM\ManyToMany(targetEntity: Term::class)]
    #[ORM\JoinTable(name: 'article_related')]
    #[TermField(taxonomy: 'categories', max: 3)]
    private Collection $relatedCategories;

    /** @var Collection<int, Term> */
    #[ORM\ManyToMany(targetEntity: Term::class)]
    #[ORM\JoinTable(name: 'article_topics')]
    #[TermField(taxonomy: 'tags', max: 5, allowCreate: true)]
    private Collection $topics;
}
```

Az adminon `$this->termFields->add($form, 'mainCategory')` és `->add($form, 'relatedCategories')`. A két mező a használatban, a szűrésben és a sablonban külön marad:

- a törlés ablak és a használat-számláló külön sorban mondja meg, hogy egy elem a `mainCategory`-ban vagy a `relatedCategories`-ban hány helyen szerepel (`Article · mainCategory: 2`, `Article · relatedCategories: 1`);
- `TermQueryHelper::filterByTerm($qb, 'a', 'relatedCategories', $term)` csak azokat a cikkeket adja, amelyeknél az elem a kapcsolódó kategóriák között van, a fő kategóriát nem nézi;
- `terms_of(article, 'mainCategory')` és `terms_of(article, 'relatedCategories')` a saját mezőjének elemeit adja.

## Az elem választó: `TermType`

Egy form mező, amely egy taxonómia termjeiből választ (egyet vagy többet):

```php
$builder->add('topics', TermType::class, ['taxonomy' => 'blog_topic', 'multiple' => true, 'max' => 5]);
```

| Opció | Jelentés |
| --- | --- |
| `taxonomy` | a taxonómia code-ja (kötelező, ismeretlen code kivételt dob) |
| `multiple` | több elem (a mező `ManyToMany`) |
| `max` | legfeljebb ennyi elem, csak `multiple` mellett; a Select2 és a validátor is érvényesíti |
| `only_leaves` | az alkategóriás elemek le vannak tiltva (alapértelmezés `false`) |
| `allow_create` | a szerkesztő új elemet is beírhat a mezőbe (alapértelmezés `false`), lásd lent |

A lista a taxonómia termjeit adja fa sorrendben, a szinteket kötőjellel behúzva; az offline elemek ott vannak, `(offline)` jelöléssel (a mező nyelvfüggetlen, a szűrés a megjelenítésnél történik). Üres taxonómiánál a mező súgója jelzi.

A Select2-t a Sonata admin maga csinálja a select-ből, a bundle-nek nincs saját JavaScriptje: a `max` és a törölhetőség a Sonata `data-sonata-select2-*` attribútumain megy, ezért egy sima Sonata admin bármelyik form oldalán működik, nem kell hozzá `assets:install`.

## Admin és jogosultság

Az elemek szerkesztője egy Sonata admin (`TermAdmin`), fa nézettel az utils-bundle `NestedTreeAdmin`-ja alapján. Egy taxonómia oldala a `taxonomy` paraméterrel nyílik (`...?taxonomy=blog_topic`): a controller megkeresi a taxonómia rejtett gyökerét, ha nincs és a felhasználó létrehozhat, létrehozza, és átirányít a fa nézetre. Jog nélkül, ha a taxonómiának még nincs eleme, egy üzenetet ír ki.

A jogosultságot az admin szokásos Sonata szerepei adják (`ROLE_HG_TAXONOMY_ADMIN_TERM_LIST`, `_EDIT`, `_CREATE`, `_DELETE`, `_ALL`, a `ROLE_SUPER_ADMIN`-t a Sonata kezeli): ezek döntik el, hogy valaki szerkeszthet-e, létrehozhat-e elemeket. A taxonómia `role` kulcsa egy *további* feltétel: ha a taxonómiának van `role`-ja, a felhasználónak azzal is rendelkeznie kell ahhoz, hogy a taxonómiát lássa a menüben és szerkessze (így valaki szerkesztheti a `blog` taxonómiát, a `categories`-t nem). A `ROLE_SUPER_ADMIN` mindent szabad. A feltételt a `TermAccessListener` tartja minden akciónál (az érintett elemek, a szülő, az átmozgatottak és a `taxonomy` paraméter taxonómiája alapján), a menü a `TaxonomyAccess::accessible()`-t használja.

**Menü és dashboard:** az oldalsó Sonata menüben a `hg_taxonomy.group` csoportba az `AdminMenuListener` a felhasználó taxonómiáit teszi (az admin `list` joga és a taxonómia `role`-ja szerint szűrve, a taxonómia ikonjával és nevével, az aktuális taxonómia kiemelve), a csoport eredeti, taxonómia nélküli eleme helyett. A dashboard kártya gombjai is a taxonómiák (a `TermAdmin::configureDashboardActions()`), az alap "új" és "lista" gomb nélkül. A csoport címe a `hg_taxonomy.group` fordítási kulcs.

**A fa nézet:** a fa gyökércsomópontja a taxonómia (neve és ikonja, nem mozgatható), alatta az elemek: levél `fa fa-tag`, alkategóriás `fa fa-folder-o`, offline (vagy offline szülő alatti) `fa fa-chain-broken` ikonnal, a címek az szerkesztő nyelvén (ha nincs, az első elérhető). Ehhez az utils-bundle 8.17.1-es `getTreeIcon()` hookja kell. A `TermRepository::getHierarchy()` egy lekérdezéssel hozzáteszi a csomópontokhoz a címeket (`titles`) és a `hidden` jelzőt.

**Mélység:** a `#[TermDepth]` constraint a `Term`-en (és a `TermDepthRule`) szerveroldalon őrzi, hogy az elem szülője ugyanabból a taxonómiából való, nem az elem saját részfájában van, és az elem a leszármazottaival együtt nem megy mélyebbre, mint a taxonómia `max_depth`-je. Az átmozgatást (`reorderAction`) is ellenőrzi: szabálytalan mozgatásra `422` és hibaüzenet, az utils-bundle 8.17.2-től a fa-szerkesztő ezt kiírja és újratölti a fát (előtte a csomópont a felületen odébb maradt, amíg az oldalt újra nem töltötték).

**Az elem szerkesztő formja:** a `TermAdmin` formján a cím és a slug nyelvenként, fülekkel (a2lix `TranslationsType`; egy nyelvnél nincs fül, ezt az utils-bundle widgetje adja), az `online` jelző, és többszintű taxonómiánál a szülő (`TermParentType`: ugyanabból a taxonómiából, az elem és a leszármazottai nélkül, a legfelső szint a gyökér, és csak olyan szülő, amely mellett az elem részfástul a `max_depth`-en belül marad). Az "új alá tartozó elem" ablakban a szülő mező nincs, a szülő a megnyitott elem. Lapos taxonómiánál az elem a gyökér alá kerül. A gyökér szerkesztő formján csak a taxonómia neve látszik.

Validáció: legalább egy nyelven cím kell (`#[TermTitled]`), a slug kisbetű, szám és kötőjel (`^[a-z0-9]+(-[a-z0-9]+)*$`), és taxonómián és nyelven belül egyedi (`#[UniqueTermSlug]`, a hiba az adott nyelv slug mezőjén jelenik meg). Üres slugot a `TermSlugListener` generál mentéskor.

**Törlés:** a törölt elem gyerekei nem vesznek el: a Sonata admin az entitás-kezelővel töröl, és a szülő oszlop adatbázis-kulcsa a teljes részfát elvinné, ezért a `TermController::preDelete()` előbb a `TermRepository::liftChildren()`-nel a törölt elem helyére (a szülője alá) emeli a gyerekeket. A fordítások az adatbázis kulcs `ON DELETE CASCADE`-jével mennek.

**Használat és áthelyezés (merge):** a `TermUsageCounter` megszámolja, hol használják az elemet: az összes `#[TermField]` mezőt végigjárja a Doctrine metaadatból, mezőnként egy lekérdezéssel (`usages()`, `count()`, a fához a `countAll($taxonomy)`). A fa nézetben az elem neve mellett zárójelben a használatok száma látszik ("Haj (12)"), az elem oldalán a fejlécben "Összesen 12 helyen használt". A fában a szám kikapcsolható (`hgabka_taxonomy.admin.tree_usage_count: false`): ilyenkor a fa nem számol (egy lekérdezéssel kevesebb), a szám csak az elem fejlécében és a törlés ablakban látszik. A törlés ablak (a `TermController` a saját sablonját adja a fa szerkesztőhöz: `@HgabkaTaxonomy/Admin/list.html.twig`) felsorolja, melyik entitás melyik mezőjében használt, és két utat ad: **törlés** (a hivatkozások lekerülnek, a gyerekek feljebb kerülnek), vagy **áthelyezés egy másik elemre**: a `TermMerger` a hivatkozásokat átírja a kiválasztott elemre (aki mindkettőt használta, csak az újat tartja meg, másolat nélkül), majd törli a régit. Csak ugyanannak a taxonómiának az elemére lehet áthelyezni, a gyökérre nem, és olyan elemre sem, amelynek alkategóriái vannak, ha van olyan mező, amely csak a legalsó szintű elemet fogadja. Az áthelyezés (`merge` művelet) a Sonata `DELETE` jogával fut, CSRF-tokennel.

A `TermType` választó erre nem vonatkozik: aki egy entitást szerkeszthet, az bármelyik taxonómia termjét kiválaszthatja.

## Tag oldal és az elemek a sablonokban

**Az elemhez tartozó entitások** (egy tag oldal, egy szűrő): a `TermQueryHelper` egy meglévő `QueryBuilder`-t szűkít, nem futtatja le, így lehet lapozni, rendezni, számolni.

```php
#[Route('/cimke/{slug}', name: 'tag')]
public function tag(#[MapTerm('blog_topic')] Term $term, PostRepository $posts, TermQueryHelper $queries): Response
{
    $qb = $posts->createQueryBuilder('p')->andWhere('p.online = true');
    $queries->filterByTerm($qb, 'p', 'topics', $term);   // az elemhez és az alá tartozókhoz rendelt bejegyzések

    return $this->render('tag.html.twig', ['term' => $term, 'posts' => $paginator->paginate($qb)]);
}
```

- **A hozzárendelés lefelé összegződik, felfelé nem öröklődik:** a "Női parfüm" elemhez rendelt entitás a "Parfüm" oldalán is szerepel, de ha egy entitás csak az általános "Parfüm" elemhez van rendelve, nem tartozik a "Női parfüm"-höz. `TermScope::Subtree` (alapértelmezés: az elem és az alá tartozók) vagy `TermScope::Exact` (csak ez az elem).
- `filterByTerms($qb, $alias, $field, $terms, TermMatch::Any|All, $scope)`: bármelyik vagy mindegyik elemhez tartozók (pl. "címke1 ÉS címke2" szűrő). Elemek nélkül a lekérdezés változatlan.
- A feltétel `EXISTS` alkérdés (többértékű mező) vagy `IN` (egyértékű), nem join: ha egy entitás az elem két alelemét is használja, egy sor marad, és a `Paginator` meg a számlálás helyes. Több szűrő és saját feltételek együtt is működnek.
- Az offline elem (és ami alatta van) nincs ott: a szűrő nem ad találatot rá. Az adminhoz az utolsó paraméter (`$onlyVisible = false`).
- `$queries->count($term, Post::class, 'topics', $scope)`: hány entitás tartozik az elemhez (egy entitás egyszer számít).

**`#[MapTerm('taxonomia', parameter: 'slug')]`:** a controller argumentuma a route `{slug}` paraméteréből az elem a kérés nyelvén. Ismeretlen slug, offline elem és olyan elem, amelynek nincs címe a nyelven: 404. Egy elem másik nyelvű slugja átirányít a kérés nyelvű slugra 301-gyel (a query megmarad). Az átirányítást egy kivétel (`TermRedirectException`) és a `TermRedirectListener` végzi, az URL a projekt route-ja marad, a bundle csak a slugot adja (`term.slug(locale)`).

**`TermResolver`:** `resolve($taxonomy, $slug, $locale)` (`ResolvedTerm`: az elem, a helyes slug, kell-e átirányítani), `breadcrumb($term, $locale)` (az elem és az alatta lévők útvonala a gyökér nélkül), `termsOf($entity, $field, $locale)` (az entitás elemei fa sorrendben, csak a láthatók), `effectiveTermsOf(...)` (és az elemek feletti elemek, mindegyik egyszer).

**Twig:** `terms_of(entity, 'topics')`, `effective_terms_of(entity, 'topics')`, `term_tree('taxonomia')`, `term_breadcrumb(term)`, `term_count(term, 'App\\Entity\\Post', 'topics', 'subtree'|'exact')`. A nyelv alapból a kérésé, megadható. A cím és a slug nyelvfüggő: `term.title('hu')`, `term.slug('hu')` (egy betöltött entitás a `term.title`-t a saját aktuális nyelvén adja).

## Headless API

A végpontok a node-bundle (8.23-tól) `GET /openapi.json` OpenAPI leírásában is benne vannak, ha mindkét API importálva van.

Csak olvasható JSON API a taxonómiákhoz és az elemekhez, a node-bundle oldal API-jának mintájára. Az útvonalak opt-in: a projekt a `config/routes.yaml`-ban a választott prefixszel importálja.

```yaml
hgabka_taxonomy_api:
    resource: '@HgabkaTaxonomyBundle/config/routing_api.yaml'
    prefix: /api/v1
```

| Végpont | Válasz |
| --- | --- |
| `GET /taxonomies?locale=hu` | `{locale, taxonomies: [{code, name, maxDepth, hierarchical}]}`, a név a nyelven fordítva |
| `GET /taxonomies/{code}/{locale}/terms` | `{taxonomy, locale, terms}`: az elemek fa sorrendben, mindegyik `level`-lel; `?tree=1`-gyel fa (`children`) |
| `GET /taxonomies/{code}/{locale}/terms/{slug}` | egy elem teljes alakja, + `canonicalSlug`, `ancestors` (a felette lévők), `children` (az első szint alatta) |

- Az elem teljes alakja: `{id, taxonomy, locale, title, slug, level, parentId, path, translations}` (`translations`: `{nyelv: {title, slug}}`), az összefoglaló: `{id, taxonomy, title, slug, path}`. A `parentId` a legfelső szintű elemnél `null` (a rejtett gyökér nem látszik).
- Csak azok az elemek látszanak, amelyek ott vannak a webnek: online, nincs offline szülőjük, és van címük a kért nyelven. Ismeretlen taxonómia, nyelv (ami nincs a projekt `requiredlocales`-ében) vagy elem: 404.
- Egy elem másik nyelvű slugja is megtalálja: a `canonicalSlug` a kért nyelvű slug, a frontend oda irányít át (az API nem irányít át).
- A válaszok cache-elhetők (`public`, `max-age`, `ETag`): `hgabka_taxonomy.api.cache_max_age` (alapból 300 másodperc).
- Bővítés: egy `TermNormalizerInterface` implementáció (autoconfiguration, `hgabka_taxonomy.term_normalizer`) kulcsokat ad az elem alakjához (pl. ikon, szín); a bundle kulcsait nem írhatja felül.
- **Az elemek az oldalak API-jában:** ha a node-bundle telepítve van, és a `hgabka_taxonomy.api.page_terms` be van kapcsolva (alapból igen), a node-bundle oldal API-jában (`PageNormalizeEvent`) egy olyan oldal, amelyen van `#[TermField]` mező, kap egy `terms` kulcsot: `{mező: [összefoglalók]}` (egyértékű mezőnél az összefoglaló vagy `null`). Máshová a `TermSerializer::serializeFor($entity, $field, $locale)` ad ugyanilyen alakot (pl. egy pagepart normalizerében).

## Külső entitások (pl. `Media`): `external_fields`

Más bundle entitására (pl. a média-bundle `Media`-ja) nem lehet `#[TermField]`-es property-t tenni. Ezeket a konfigban lehet elem mezővel ellátni, az elemek ilyenkor a `hg_taxonomy_term_assignment` táblába kerülnek (az entitás osztálya + azonosítója + a mező neve + az elem; az elemhez valódi külső kulcs tartozik, az entitáshoz nem):

```yaml
hgabka_taxonomy:
    external_fields:
        media_tags:
            target: Hgabka\MediaBundle\Entity\Media
            field: tags            # nem property, csak a mező neve
            taxonomy: tags
            max: 5                 # csak több elemes mezőnél
            # multiple: false      # egy elemes mező
            # allow_create: true   # alapból a taxonómia beállítása
            # only_leaves: true
            form_type: Hgabka\MediaBundle\Form\File\FileType   # ebbe a formba kerül be a mező
```

- A `form_type`-ba a bundle egy nem leképezett `TermType` mezőt tesz, a mentéskor az elemek az entitással együtt mentődnek (új entitásnál a flush után, amikor már van azonosítója). A `max`, `only_leaves` és az `allow_create` ugyanúgy érvényes, mint a property-s mezőknél. Ha nincs `form_type`, a mezőt kódból lehet kitölteni.
- Kódból: `TermAssigner::get($media, 'tags')`, `assign($media, 'tags', $terms)` (nem flush-ol).
- A lekérdezés, a Twig (`terms_of(media, 'tags')`), a használat-számláló, az egyesítés (merge) és a törlés ablak úgy kezeli, mint a property-s mezőket.
- A törölt entitás elemei a törléssel (az entitás managerrel) együtt törlődnek. Ha az entitás más úton tűnt el (pl. SQL), a `bin/console hgabka:taxonomy:prune` törli a hozzárendeléseit (`--dry-run`: csak számolja). Jelzi még az olyan taxonómia elemeit, ami már nincs a konfigban, a kétszer létező gyökereket és a `max_depth`-nél mélyebb elemeket, ezekhez nem nyúl.
- Az `external_fields` hibáit (ismeretlen taxonómia vagy osztály, kétszer megadott mező, `max` egy elemes mezőn) ugyanaz a `TermFieldCacheWarmer` jelzi, mint a `#[TermField]` hibáit.

## Fejlesztés

```bash
ddev start
ddev composer install
ddev exec vendor/bin/phpunit
ddev exec vendor/bin/phpstan analyse
```
