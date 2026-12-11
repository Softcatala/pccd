<?php

/**
 * This file is part of PCCD.
 *
 * (c) Pere Orga Esteve <pere@orga.cat>
 * (c) Víctor Pàmies i Riudor <vpamies@gmail.com>
 *
 * This source file is subject to the AGPL license that is bundled with this
 * source code in the file LICENSE.
 */

use Pdo\Mysql;

/**
 * Base URL of the site, used for absolute URLs in meta tags and canonical URLs.
 */
const BASE_URL = 'https://pccd.dites.cat';

/**
 * Primary color used throughout the site.
 * Value matches --color-primary defined in src/css/variables.css.
 */
const COLOR_PRIMARY = '#2b5797';

/**
 * CSS breakpoints for responsive design.
 * Values match the breakpoints defined in src/css/variables.css.
 */
const BREAKPOINT_MD = '(width >= 576px)';
const BREAKPOINT_LG = '(width >= 768px)';

/**
 * Prefix for all APCu cache keys.
 */
const CACHE_KEY_PREFIX = 'pccd:';

/**
 * Default characters to trim, including whitespace and null byte.
 * Used when providing additional characters to trim(), rtrim(), or ltrim().
 */
const DEFAULT_TRIM_CHARS = " \f\n\r\t\v\x00";

/**
 * Default cache headers for static files.
 * Used in og_image.php.
 */
const STATIC_ASSETS_CACHE_HEADER = 'public, max-age=31536000, immutable';

/**
 * Handles rendering of pages, with their meta tags and side blocks.
 */
final class PageRenderer
{
    /**
     * Static pages with simple URL routing (e.g. /credits → credits page).
     *
     * Each page must have a corresponding PHP file in src/pages/ directory.
     * Used by route_request() for URL routing.
     */
    public const array STATIC_PAGE_NAMES = [
        'credits',
        'fonts',
        'instruccions',
        'llibres',
        'projecte',
        'top100',
        'top10000',
    ];

    /**
     * The maximum age for dynamic pages in seconds.
     *
     * This is used to set the Cache-Control header for dynamic pages, and is
     * specially useful for our JS-based prefetch mechanism.
     */
    private const int CACHE_MAX_AGE_DYNAMIC_PAGES = 900;

    /**
     * All page names that can be rendered, including dynamic routes.
     */
    private const array PAGE_NAMES = [
        ...self::STATIC_PAGE_NAMES,
        'obra',
        'paremiotipus',
        'search',
    ];

    public readonly string $name;

    public readonly string $mainContent;

    public readonly string $sideBlocks;

    private static string $title;

    private static string $paremiotipusBlocks;

    private static string $canonicalUrl = '';

    private static string $metaDescription = '';

    private static string $metaImage = '';

    private static string $ogAudioUrl = '';

    private static OgType $ogType = OgType::ARTICLE;

    private static TwitterCardType $twitterCardType = TwitterCardType::SUMMARY;

    /**
     * Initializes the page renderer, setting up the page name, main content, and side blocks.
     *
     * This information is needed to render the template.
     */
    public function __construct()
    {
        $this->name = $this->getPageName();
        $this->mainContent = $this->renderMainContent();
        $this->sideBlocks = $this->renderSideBlocks();
    }

    /**
     * Gets the current page title.
     */
    public function getTitle(): string
    {
        return self::$title;
    }

    /**
     * Gets the rendered meta tags for the current page, including Open Graph and Twitter tags.
     */
    public function renderPageMetaTags(): string
    {
        $meta_tags = [];

        if ($this->name === 'search' && !$this->isHomepage()) {
            // Do not index search pages that are not the homepage.
            $meta_tags[] = '<meta name="robots" content="noindex">';
        }

        $meta_tags[] = '<meta property="og:type" content="' . self::$ogType->value . '">';

        if (self::$metaDescription !== '') {
            $meta_tags[] = '<meta name="description" property="og:description" content="' . self::$metaDescription . '">';
        }

        if (self::$metaImage !== '') {
            $meta_tags[] = '<meta property="og:image" content="' . self::$metaImage . '">';
            $meta_tags[] = '<meta name="twitter:card" content="' . self::$twitterCardType->value . '">';
        }

        if (self::$ogAudioUrl !== '') {
            $meta_tags[] = '<meta property="og:audio" content="' . self::$ogAudioUrl . '">';
        }

        if (self::$canonicalUrl !== '') {
            $meta_tags[] = '<link rel="canonical" href="' . self::$canonicalUrl . '">';
        }

        return implode("\n", $meta_tags);
    }

    /**
     * Sets the page title.
     */
    public static function setTitle(string $title): void
    {
        self::$title = prepare_field($title, escape_html: false, end_with_dot: false);
    }

    /**
     * Sets the HTML blocks for the paremiotipus side section.
     */
    public static function setParemiotipusBlocks(string $blocks): void
    {
        self::$paremiotipusBlocks = $blocks;
    }

    /**
     * Sets the canonical URL for the page.
     */
    public static function setCanonicalUrl(string $url): void
    {
        self::$canonicalUrl = $url;
    }

    /**
     * Sets the meta description for the page.
     */
    public static function setMetaDescription(string $description): void
    {
        self::$metaDescription = $description;
    }

    /**
     * Sets the meta image URL for the page.
     */
    public static function setMetaImage(string $image_url): void
    {
        self::$metaImage = $image_url;
    }

    /**
     * Sets the Open Graph audio URL for the page.
     */
    public static function setOgAudioUrl(string $audio_url): void
    {
        self::$ogAudioUrl = $audio_url;
    }

    /**
     * Sets the Open Graph type for the page.
     */
    public static function setOgType(OgType $og_type): void
    {
        self::$ogType = $og_type;
    }

    /**
     * Sets the Twitter card type.
     */
    public static function setTwitterCardType(TwitterCardType $type): void
    {
        self::$twitterCardType = $type;
    }

    /**
     * Outputs the CSS content for the current page.
     *
     * Returns page-specific CSS if it exists, otherwise falls back to base.css.
     */
    public function printCss(): void
    {
        $page_css_file = __DIR__ . "/../docroot/css/pages/{$this->name}.min.css";
        if (file_exists($page_css_file)) {
            readfile($page_css_file);
        } else {
            readfile(__DIR__ . '/../docroot/css/base.min.css');
        }
    }

    /**
     * Outputs the JavaScript content for the current page.
     *
     * Returns page-specific JS for certain pages followed by the main app.min.js.
     */
    public function printJs(): void
    {
        $page_js_file = __DIR__ . "/../docroot/js/pages/{$this->name}.min.js";
        if (file_exists($page_js_file)) {
            readfile($page_js_file);
        }

        readfile(__DIR__ . '/../docroot/js/app.min.js');
    }

    /**
     * Renders the page by including the main template and setting cache headers.
     */
    public static function render(): void
    {
        header('Cache-Control: public, max-age=' . self::CACHE_MAX_AGE_DYNAMIC_PAGES);

        // Include the page template.
        require __DIR__ . '/templates/main.php';
    }

    /**
     * Returns the rendered footer for the current page.
     */
    public function renderFooter(): string
    {
        $footer = '<p>' . format_nombre(get_modisme_count()) . '&nbsp;fitxes, corresponents a ' . format_nombre(get_paremiotipus_count()) . '&nbsp;paremiotipus, recollides de ' . format_nombre(get_font_count()) . '&nbsp;fonts i ' . format_nombre(get_informant_count()) . '&nbsp;informants. Última actualització: ' . get_latest_db_date() . '</p>';
        $footer .= '<p>' . get_copyright_notice() . '</p>';

        return $footer;
    }

    /**
     * Checks if the current page is the homepage.
     *
     * The homepage is defined as the first search results page with no
     * search query.
     */
    private function isHomepage(): bool
    {
        return $this->name === 'search'
            && (!isset($_GET['cerca']) || $_GET['cerca'] === '')
            && get_search_page_number() === 1;
    }

    /**
     * Returns the current page name based on the query parameters.
     */
    private function getPageName(): string
    {
        foreach (self::PAGE_NAMES as $page) {
            if (isset($_GET[$page])) {
                return $page;
            }
        }

        // Default to the search page, which is also the homepage.
        return 'search';
    }

    /**
     * Returns the rendered main content for the current page.
     */
    private function renderMainContent(): string
    {
        if (!ob_start()) {
            throw new RuntimeException('Failed to start output buffering.');
        }

        require __DIR__ . "/pages/{$this->name}.php";
        $main_content = ob_get_clean();

        if ($main_content === false) {
            throw new RuntimeException('Failed to get buffered page content.');
        }

        return $main_content;
    }

    /**
     * Returns the rendered books block for the sidebar.
     */
    private function renderBooksBlock(): string
    {
        $block = '<div class="bloc bloc-books">';
        $block .= '<p><a href="/llibres">Llibres de l\'autor</a></p>';
        $block .= get_random_book()->render(preload: true, preload_media: BREAKPOINT_LG);
        $block .= '</div>';

        return $block;
    }

    /**
     * Returns the rendered credits block for the sidebar.
     */
    private function renderCreditsBlock(): string
    {
        $block = '<div class="bloc bloc-credits bloc-white">';
        $block .= '<p>Un projecte de:</p>';
        $block .= '<p><a href="https://vpamies.dites.cat">dites.cat</a></p>';
        $block .= '<p><a href="https://www.softcatala.org"><img alt="Softcatalà" width="120" height="80" src="/img/logo-softcatala.svg"></a></p>';
        $block .= '</div>';

        return $block;
    }

    /**
     * Returns the rendered top 100 paremiotipus block for the sidebar.
     */
    private function renderTop100Block(): string
    {
        $random_paremiotipus = get_random_top_paremiotipus(100);
        $block = '<div class="bloc" data-nosnippet>';
        $block .= '<p class="text-balance">«<a href="' . get_paremiotipus_url($random_paremiotipus) . '">';
        $block .= get_paremiotipus_display($random_paremiotipus);
        $block .= '</a>»</p>';
        $block .= '<div class="footer"><a href="/top100">Les 100 parèmies més citades</a></div>';
        $block .= '</div>';

        return $block;
    }

    /**
     * Returns the rendered top 10,000 paremiotipus block for the sidebar.
     */
    private function renderTop10000Block(): string
    {
        $random_paremiotipus = get_random_top_paremiotipus(10000);
        $block = '<div class="bloc" data-nosnippet>';
        $block .= '<p class="text-balance">«<a href="' . get_paremiotipus_url($random_paremiotipus) . '">';
        $block .= get_paremiotipus_display($random_paremiotipus);
        $block .= '</a>»</p>';
        $block .= '<div class="footer">Les 10.000 parèmies més citades</div>';
        $block .= '</div>';

        return $block;
    }

    /**
     * Returns the rendered sidebar blocks for the current page.
     */
    private function renderSideBlocks(): string
    {
        $blocks = '';
        if ($this->name === 'search') {
            $blocks .= $this->renderTop100Block();
            $blocks .= $this->renderBooksBlock();
        } elseif ($this->name === 'paremiotipus') {
            $blocks .= self::$paremiotipusBlocks;
        }
        $blocks .= $this->renderCreditsBlock();
        if ($this->name !== 'search') {
            $blocks .= $this->renderTop10000Block();
        }

        return $blocks;
    }
}

/**
 * Data class representing a bibliographic work (Obra).
 */
final readonly class Obra
{
    public string $Identificador;

    public string $Títol;

    public string $Imatge;

    public string $Preu;

    public string $Any_edició;

    public string $Pàgines;

    public string $Registres;

    public string $Any;

    public string $Autor;

    public string $Collecció;

    public string $Data_compra;

    public string $Edició;

    public string $Editorial;

    public string $Idioma;

    public string $ISBN;

    public string $Lloc_compra;

    public string $Municipi;

    public string $Núm_collecció;

    public string $Observacions;

    public string $URL;

    public string $Varietat_dialectal;

    public string $Temàtica;

    /**
     * Returns whether the work may be a printed book.
     */
    public function isBook(): bool
    {
        return $this->ISBN !== '' || $this->Data_compra !== '' || $this->Lloc_compra !== '';
    }
}

/**
 * Data class representing a book by Víctor Pàmies, with rendering logic for HTML output.
 */
final readonly class Book
{
    private string $Imatge;

    private string $Títol;

    private string $URL;

    /**
     * Renders the book as HTML, optionally with lazy loading and preload options.
     *
     * Set lazy_loading to false to disable lazy loading.
     * Set preload to true to preload the image.
     * The preload_media parameter specifies the media query for preloading.
     */
    public function render(bool $lazy_loading = true, bool $preload = false, string $preload_media = ''): string
    {
        $html = '';
        if ($this->URL !== '') {
            $html .= '<a href="' . $this->URL . '" title="' . htmlspecialchars($this->Títol) . '">';
        }
        $html .= render_image_tags(
            file_name: $this->Imatge,
            path: '/img/obres/',
            alt_text: 'Coberta ' . $this->Títol,
            lazy_loading: $lazy_loading,
            preload: $preload,
            preload_media: $preload_media
        );
        if ($this->URL !== '') {
            $html .= '</a>';
        }

        return $html;
    }
}

/**
 * Enum for Open Graph types.
 */
enum OgType: string
{
    case ARTICLE = 'article';

    case WEBSITE = 'website';

    case BOOK = 'book';
}

/**
 * Enum for Twitter card types.
 */
enum TwitterCardType: string
{
    case SUMMARY = 'summary';

    case SUMMARY_LARGE_IMAGE = 'summary_large_image';
}

/**
 * Enum for search modes.
 *
 * This enum defines the different search modes available in the application.
 * It includes both public-facing modes, which are selectable by the user,
 * and internal modes used for specific query types.
 */
enum SearchMode: string
{
    // The string values are used directly in public-facing URLs as query
    // parameters for search pages. Changing them may break existing links in
    // external sites.
    case CONTAINS = 'conté';

    case STARTS_WITH = 'comença';

    case ENDS_WITH = 'acaba';

    case EXACT = 'coincident';

    // Internal search modes.
    case WHOLE_SENTENCE = 'whole_sentence';

    case WILDCARD = 'wildcard';

    /**
     * Returns the user-facing label for a search mode.
     *
     * This method serves a dual purpose:
     * 1. It provides the human-readable label for modes that are public.
     * 2. It implicitly defines which modes are public by returning a string
     *    label. For internal modes, it returns null.
     */
    public function getPublicLabel(): ?string
    {
        return match ($this) {
            self::CONTAINS => 'conté',
            self::STARTS_WITH => 'comença per',
            self::ENDS_WITH => 'acaba en',
            self::EXACT => 'coincident',
            default => null,
        };
    }
}

/**
 * Generic cache wrapper to get data from cache (APCu).
 *
 * The key parameter specifies the cache key to use for storing/retrieving the value.
 *
 * @template T
 *
 * @param callable(): T $callback The callback to generate the value if not cached.
 *
 * @return T The cached value, or the result of the callback if not cached.
 */
function cache_get(string $key, callable $callback): mixed
{
    $apcu_is_available = function_exists('apcu_enabled') && apcu_enabled();
    if (!$apcu_is_available) {
        return $callback();
    }

    $cache_key = CACHE_KEY_PREFIX . $key;

    return apcu_entry($cache_key, static fn () => $callback());
}

/**
 * Returns a cached integer result from a COUNT query.
 *
 * The cache_key parameter specifies the cache key to use.
 * The query parameter specifies a query that returns a single value.
 */
function get_cached_count(string $cache_key, string $query): int
{
    return cache_get($cache_key, static fn (): int => (int) db_query($query)->fetchColumn());
}

/**
 * Returns a cached array of values keyed by the first selected column.
 *
 * The cache_key parameter specifies the cache key to use.
 * The query parameter specifies a query selecting the key column first and the
 * value column second.
 *
 * The connection fetches string values. PHP may coerce numeric string keys to integers.
 *
 * @return array<array-key, string>
 */
function get_cached_key_value_list(string $cache_key, string $query): array
{
    /** @var array<array-key, string> */
    return cache_get($cache_key, static fn (): array => db_query($query)->fetchAll(PDO::FETCH_KEY_PAIR));
}

/**
 * Transforms plain text into valid HTML turning URLs into links.
 *
 * The text parameter contains the input text to escape and linkify.
 * The property parameter specifies the property attribute to add to links.
 *
 * Uses ENT_COMPAT (not the PHP 8.1+ default ENT_QUOTES) so single quotes are
 * left unescaped. That matters because this function escapes first, then
 * matches URLs with a regex that treats ' as trailing punctuation, then puts
 * the match into a double-quoted href. With ENT_QUOTES, a trailing &#039;
 * entity can be partially absorbed into the URL (e.g. 'https://a.cat' becomes
 * href="https://a.cat&#039"). Elsewhere in the codebase, htmlspecialchars()
 * with default flags is used.
 */
function html_escape_and_link_urls(string $text, string $property = ''): string
{
    $escaped = htmlspecialchars($text, ENT_COMPAT | ENT_SUBSTITUTE | ENT_HTML5);
    $pattern = '/(https?:\/\/[^\s]+?)(?=[.,;:!?)"\']*(?:\s|&gt;|$))/';

    $output = preg_replace_callback($pattern, static function (array $matches) use ($property): string {
        $url = $matches[1];
        $attributes = 'class="external" target="_blank" rel="noopener" href="' . $url . '"';
        if ($property !== '') {
            $attributes .= ' property="' . $property . '"';
        }

        return "<a {$attributes}>{$url}</a>";
    }, $escaped);

    assert(is_string($output));

    return $output;
}

/**
 * Returns the database connection.
 */
function get_db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    // Potentially, set environment variables in a local file.
    // if (file_exists(__DIR__ . '/db_settings.local.php')) {
    //    require __DIR__ . '/db_settings.local.php';
    // }

    $host = getenv('MYSQL_HOSTNAME');
    $db_name = getenv('MYSQL_DATABASE');
    $user = getenv('MYSQL_USER');
    $password = getenv('MYSQL_PASSWORD');

    if ($host === false || $db_name === false || $user === false || $password === false) {
        throw new RuntimeException('Database environment variables are not set.');
    }

    $pdo = new PDO("mysql:host={$host};dbname={$db_name};charset=utf8mb4", $user, $password, [
        Mysql::ATTR_MULTI_STATEMENTS => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_ORACLE_NULLS => PDO::NULL_TO_STRING,
        PDO::ATTR_STRINGIFY_FETCHES => true,
    ]);

    return $pdo;
}

/**
 * Prepares a SQL statement.
 */
function db_prepare(string $query): PDOStatement
{
    $stmt = get_db()->prepare($query);
    if ($stmt === false) {
        throw new RuntimeException('Failed to prepare database statement.');
    }

    return $stmt;
}

/**
 * Executes a SQL query directly.
 */
function db_query(string $query): PDOStatement
{
    $stmt = get_db()->query($query);
    if ($stmt === false) {
        throw new RuntimeException('Failed to execute database query.');
    }

    return $stmt;
}

/**
 * Executes a SQL query and returns the first column of every row.
 *
 * get_db() stringifies fetched values and converts NULL to an empty string.
 *
 * @return list<string>
 */
function db_query_and_fetch_column(string $query): array
{
    /** @var list<string> */
    return db_query($query)->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Trims and removes newlines, extra spaces and unsafe characters from the provided string.
 *
 * The input parameter contains the string to prepare.
 * Set escape_html to false to disable HTML escaping.
 * Set end_with_dot to false to prevent ensuring the string ends with a dot or punctuation.
 */
function prepare_field(string $input, bool $escape_html = true, bool $end_with_dot = true): string
{
    // Remove unsafe characters in attributes (https://htmlhint.com/docs/user-guide/rules/attr-unsafe-chars).
    $text = str_replace(["\u{00AD}", "\u{200E}"], '', $input);

    // Remove newlines and extra spaces.
    // https://html-validate.org/rules/attr-delimiter.html.
    // https://html-validate.org/rules/no-trailing-whitespace.html.
    // https://htmlhint.com/docs/user-guide/rules/attr-whitespace.
    $text = preg_replace('/\s+/', ' ', $text);
    assert(is_string($text));

    if ($escape_html) {
        $text = htmlspecialchars($text);
    }

    if ($end_with_dot) {
        // Remove any existing trailing dot character.
        $text = rtrim($text, '.' . DEFAULT_TRIM_CHARS);

        $ending_punctuation = ['?', '!', '…', ';', '*'];
        $needs_dot = true;
        foreach ($ending_punctuation as $punct) {
            if (str_ends_with($text, $punct)) {
                $needs_dot = false;

                break;
            }
        }

        if ($needs_dot) {
            $text .= '.';
        }
    }

    return mb_trim($text);
}

/**
 * Gets the current search page number, defaulting to 1.
 */
function get_search_page_number(): int
{
    if (isset($_GET['pagina']) && is_string($_GET['pagina'])) {
        $pagina = (int) $_GET['pagina'];
        if ($pagina > 0) {
            return $pagina;
        }
    }

    return 1;
}

/**
 * Returns the paremiotipus name for display.
 *
 * The paremiotipus parameter specifies the identifier.
 * Set use_fallback_string to false to prevent using the input as fallback if not found.
 */
function get_paremiotipus_display(string $paremiotipus, bool $use_fallback_string = true): string
{
    static $stmt = null;
    if ($stmt === null) {
        $stmt = db_prepare('SELECT `Display` FROM `paremiotipus_display` WHERE `Paremiotipus` = :paremiotipus');
    }

    $display = cache_get("display:{$paremiotipus}", static function () use ($paremiotipus, $stmt): string {
        $stmt->execute([':paremiotipus' => $paremiotipus]);
        $value = $stmt->fetchColumn();
        if (!is_string($value)) {
            error_log("Error: paremiotipus '{$paremiotipus}' not found in paremiotipus_display table");

            return '';
        }

        return $value;
    });

    if ($display === '' && $use_fallback_string) {
        return $paremiotipus;
    }

    return $display;
}

/**
 * Returns the path for a paremiotipus/obra title.
 *
 * The name parameter specifies the name to convert to a slug.
 * Set encode to false to disable URL-encoding the slug.
 */
function name_to_slug(string $name, bool $encode = true): string
{
    $path = str_replace([' ', '/'], ['_', '\\'], $name);

    return $encode ? rawurlencode($path) : $path;
}

/**
 * Returns the name for a paremiotipus/obra querystring.
 *
 * The path parameter specifies the slug/path to convert back to a name.
 */
function slug_to_name(string $path): string
{
    return str_replace(['_', '\\'], [' ', '/'], $path);
}

/**
 * Returns the REQUEST_URI.
 */
function get_request_uri(): string
{
    /** @phpstan-var string $request_uri - phpstan is less clever than psalm here */
    $request_uri = $_SERVER['REQUEST_URI'];

    return $request_uri;
}

/**
 * Routes the request based on REQUEST_URI and populates $_GET accordingly.
 *
 * This centralizes routing logic in PHP, making it portable across web servers
 * (Apache, Nginx, etc.) without needing to maintain separate rewrite rules.
 */
function route_request(): void
{
    // Remove query string for path matching.
    $path = parse_url(get_request_uri(), PHP_URL_PATH);

    // Default: homepage/search (no routing needed, PageRenderer handles it).
    if (!is_string($path) || $path === '' || $path === '/') {
        return;
    }

    // Route: static pages.
    $path_without_slash = ltrim($path, '/');
    if (in_array($path_without_slash, PageRenderer::STATIC_PAGE_NAMES, strict: true)) {
        $_GET[$path_without_slash] = '';

        return;
    }

    // Decode URL-encoded characters for matching.
    $path = rawurldecode($path);

    // Route: /p/{slug} → paremiotipus page.
    if (preg_match('#^/p/(.+)$#', $path, $matches) === 1) {
        $_GET['paremiotipus'] = $matches[1];

        return;
    }

    // Route: /obra/{slug} → obra page.
    if (preg_match('#^/obra/(.+)$#', $path, $matches) === 1) {
        $_GET['obra'] = $matches[1];

        return;
    }

    // Route: /og/{slug}.png → OG image.
    if (preg_match('#^/og/(.+)\.png$#', $path, $matches) === 1) {
        require __DIR__ . '/og_image.php';
        render_og_image_and_exit($matches[1]);
    }

    // Anything else is a 404.
    return_404_and_exit();
}

/**
 * Returns a canonical URL for the paremiotipus.
 *
 * The paremiotipus parameter specifies the identifier.
 * Set absolute to true for an absolute URL.
 * Set encode_full_url to true to encode the full URL.
 */
function get_paremiotipus_url(string $paremiotipus, bool $absolute = false, bool $encode_full_url = false): string
{
    $base_url = '';
    if ($absolute) {
        $base_url = BASE_URL;
    }

    if ($encode_full_url) {
        return rawurlencode($base_url . '/p/' . name_to_slug($paremiotipus, encode: false));
    }

    return $base_url . '/p/' . name_to_slug($paremiotipus);
}

/**
 * Returns a canonical URL for the obra.
 *
 * The obra parameter specifies the identifier.
 * Set absolute to true for an absolute URL.
 */
function get_obra_url(string $obra, bool $absolute = false): string
{
    $base_url = '';
    if ($absolute) {
        $base_url = BASE_URL;
    }

    return $base_url . '/obra/' . name_to_slug($obra);
}

/**
 * Formats an integer in Catalan.
 *
 * The num parameter specifies the number to format.
 * The decimals parameter specifies the number of decimals.
 */
function format_nombre(float|int|string $num, int $decimals = 0): string
{
    return number_format((float) $num, decimals: $decimals, decimal_separator: ',', thousands_separator: '.');
}

/**
 * Returns an array of languages from the database.
 *
 * From the 00_EQUIVALENTS table, it returns `IDIOMA` values keyed by `CODI`.
 *
 * @return array<array-key, string> Array of language codes to language names.
 */
function get_idiomes(): array
{
    return get_cached_key_value_list('list:equivalents', 'SELECT `CODI`, `IDIOMA` FROM `00_EQUIVALENTS`');
}

/**
 * Gets a language name in lowercase from its language code, or an empty string.
 *
 * The input_code parameter specifies the language code to look up.
 */
function get_idioma(string $input_code): string
{
    $code = strtoupper(trim($input_code));
    $languages = get_idiomes();

    return mb_strtolower($languages[$code] ?? '');
}

/**
 * Tries to return a valid ISO 639-1/639-2 code when given a potentially wrong code coming from the database.
 *
 * The input_code parameter specifies the language code to correct.
 */
function get_idioma_iso_code(string $input_code): string
{
    $code = strtolower(trim($input_code));
    if (preg_match('/^[a-z]{2,3}$/', $code) !== 1) {
        return '';
    }

    $corrections = [
        // `ar` is the ISO code for Arabic, but in the database it is used for Aranès and Argentinian (Spanish).
        'ar' => 'oc',
        'as' => 'ast',
        // `bs` is the ISO code for Bosnian, but in the database it is used for Serbocroata.
        'bs' => 'sh',
        'll' => 'la',
        // `ne` is the ISO code Official Nepali Native, but in the database may be used for Dutch.
        // 'ne' => 'nl',
        'po' => 'pl',
        // ISO code for Provençal is missing. "pro" is for Old Provençal, and "prv" is no longer recognized. In the
        // database there is "pr", which is not assigned by ISO.
        'pr' => 'oc',
        'sa' => 'sc',
        // `si` is the ISO code of Sinhalese, but in the database it is used for Sicilian.
        'si' => 'scn',
    ];

    return $corrections[$code] ?? $code;
}

/**
 * Returns the ISO 639-1/639-2 code for a language name in Catalan.
 *
 * The input_name parameter specifies the language name in Catalan.
 */
function get_idioma_iso_code_from_name(string $input_name): string
{
    $name = mb_strtolower(trim($input_name));

    foreach (get_idiomes() as $code => $language) {
        if (mb_strtolower($language) === $name) {
            return get_idioma_iso_code((string) $code);
        }
    }

    return '';
}

/**
 * Normalize and remove special characters from a string, especially for matching a paremiotipus.
 *
 * The input_string parameter specifies the input string to normalize.
 * The search_mode parameter specifies the search mode to normalize for. If provided, the string is processed for search.
 */
function normalize_search(string $input_string, ?SearchMode $search_mode = null): string
{
    // Remove characters that may affect syntax, or that are not useful.
    $string = str_replace(
        ['"', '“', '”', '+', '.', '%', '--', '_', '(', ')', '[', ']', '{', '}', '^', '>', '<', '~', '@', '$', '|', '/', '\\'],
        '',
        $input_string
    );

    // Standarize single quotes and spacing.
    $string = str_replace(['´', '`', '’', '‘'], "'", $string);
    $string = preg_replace('/\s+/', ' ', $string);
    assert(is_string($string));

    // Fix characters for search.
    if ($search_mode === SearchMode::WHOLE_SENTENCE) {
        // Remove wildcards and unnecessary characters.
        $string = str_replace(['*', '?'], '', $string);
    } elseif ($search_mode === SearchMode::WILDCARD) {
        // Replace wildcard characters.
        $string = str_replace(['*', '?'], ['.*', '.'], $string);
    } elseif ($search_mode === SearchMode::CONTAINS) {
        // Remove characters that may affect FULL-TEXT search syntax.
        $string = str_replace(['*', '?'], '', $string);

        // Remove loose `-` operator.
        $string = str_replace(' - ', ' ', $string);

        // Remove extra characters (but keep `-`).
        $string = str_replace(
            ['«', '»', '…', ',', ':', ';', '!', '¡', '¿', '–', '—', '―', '─'],
            '',
            $string
        );

        // Build the full-text query.
        $words = preg_split('/\s+/', $string);
        assert(is_array($words));
        $string = '';
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }

            if (str_starts_with($word, '-')) {
                // Respect `-` operator.
                $string .= '-';
                $word = ltrim($word, '-');
            } else {
                // Manually put the `+` operator to ensure the word is searched.
                $string .= '+';
            }

            if (str_contains($word, '-')) {
                // See https://stackoverflow.com/a/5192800/1391963.
                $string .= '"' . $word . '"';
            } else {
                $string .= $word;
            }
            $string .= ' ';
        }
    }

    return mb_trim($string);
}

/**
 * Returns array of 00_EDITORIA `NOM` values keyed by `CODI`.
 *
 * @return array<array-key, string> Array of editorial codes to names.
 */
function get_editorials(): array
{
    return get_cached_key_value_list('list:editorials', 'SELECT `CODI`, `NOM` FROM `00_EDITORIA`');
}

/**
 * Returns array of 00_FONTS `Títol` values keyed by `Identificador`.
 *
 * Used in the paremiotipus page and in some reports.
 *
 * @return array<array-key, string> Array of font identifiers to titles.
 */
function get_fonts_paremiotipus(): array
{
    return get_cached_key_value_list('list:fonts', 'SELECT `Identificador`, `Títol` FROM `00_FONTS`');
}

/**
 * Returns the width and height of an image in docroot, or [0, 0] if undetectable.
 *
 * The file_name parameter specifies the file name of the image file.
 * The path parameter specifies the path to the image file, starting with a slash.
 *
 * @return array{int, int} Width and height, or [0, 0] when missing or unreadable.
 */
function get_image_dimensions(string $file_name, string $path): array
{
    // Reject empty or paths in name so $file_name cannot escape $path.
    if ($file_name === '' || str_contains($file_name, '/') || str_contains($file_name, '\\')) {
        return [0, 0];
    }

    $relative_path = $path . $file_name;

    return cache_get("imagesize:{$relative_path}", static function () use ($relative_path): array {
        $size = getimagesize(__DIR__ . '/../docroot' . $relative_path);
        if ($size === false) {
            return [0, 0];
        }

        [$width, $height] = $size;

        return [$width, $height];
    });
}

/**
 * Generates a <picture> tag for a GIF/JPEG/PNG image, adding AVIF/WebP alternatives.
 *
 * The file_name parameter specifies the file name of the image file.
 * The path parameter specifies the path to the image file, starting with a slash.
 * The alt_text parameter specifies the alternative text for the image.
 * Set escape_html to false to disable escaping the alternative text.
 * Set lazy_loading to false to disable lazy loading.
 * Set preload to true to add a preload HTTP header for the image.
 * The preload_media parameter adds the media rule to the preloaded image.
 */
function render_image_tags(
    string $file_name,
    string $path,
    string $alt_text = '',
    bool $escape_html = true,
    bool $lazy_loading = true,
    bool $preload = false,
    string $preload_media = ''
): string {
    $extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

    // Provide AVIF for JPEG/PNG images, and WebP for GIF.
    [$optimized_extension, $mime_type] = match ($extension) {
        'jpg', 'png' => ['avif', 'image/avif'],
        'gif' => ['webp', 'image/webp'],
        default => ['', ''],
    };

    if ($optimized_extension === '') {
        return '';
    }

    $file_url = $path . rawurlencode($file_name);
    $optimized_file = preg_replace('/\.' . $extension . '$/i', '.' . $optimized_extension, $file_name);
    assert(is_string($optimized_file));
    $optimized_file_url = $path . rawurlencode($optimized_file);

    $image_tags = '<picture>';
    $image_tags .= '<source srcset="' . $optimized_file_url . '" type="' . $mime_type . '">';
    $image_tags .= '<img alt="' . ($escape_html ? htmlspecialchars($alt_text) : $alt_text) . '"';
    if ($lazy_loading) {
        $image_tags .= ' loading="lazy"';
    }
    $dimensions = get_image_dimensions($file_name, $path);
    if ($dimensions[0] > 0 && $dimensions[1] > 0) {
        $image_tags .= ' width="' . $dimensions[0] . '" height="' . $dimensions[1] . '"';
    }
    $image_tags .= ' src="' . $file_url . '">';
    $image_tags .= '</picture>';

    if ($preload) {
        // For using preload/lazyload at the same time, see https://news.ycombinator.com/item?id=46574640.
        preload_image_header($optimized_file_url, media: $preload_media, type: $mime_type);
    }

    return $image_tags;
}

/**
 * Adds an HTTP header to preload an image.
 *
 * The url parameter specifies the URL of the image to preload.
 * The media parameter specifies the media attribute for the preload header.
 * The type parameter specifies the MIME type of the image.
 */
function preload_image_header(string $url, string $media = '', string $type = ''): void
{
    $header = "Link: <{$url}>; rel=preload; as=image";
    if ($type !== '') {
        $header .= "; type={$type}";
    }
    if ($media !== '') {
        $header .= "; media=\"{$media}\"";
    }
    header($header);

    // TODO:
    // Send the Link header as an HTTP 103 Early Hints response when the SAPI
    // supports it, so the browser can start preloading the image before the
    // full HTML content is generated. Only FrankenPHP implements
    // headers_send(); on Apache and PHP-FPM the Link header is still sent with
    // the final response.
    //
    // The expected gain is small: pages are generated very quickly. An earlier
    // ob_flush()/flush() experiment already pushed the response headers early,
    // and benchmarking with Chrome DevTools and curl showed improvements of
    // only ~2-5ms in the time for headers to be received, or ~12-17ms when
    // moving the preload logic to the top of a long paremiotipus page, both
    // well below the threshold of human perception.
    //
    // This could be enabled in the future, if slower pages with images emerge.
    //
    // if (function_exists('headers_send') && !headers_sent()) {
    //    headers_send(103);
    // }
}

/**
 * Returns an HTTP 404 page and exits.
 *
 * If input_paremiotipus is not empty, suggests to visit that paremiotipus page (which should exist).
 */
function return_404_and_exit(string $input_paremiotipus = ''): never
{
    http_response_code(404);

    readfile(__DIR__ . '/../docroot/404.html');

    if ($input_paremiotipus !== '') {
        $url = get_paremiotipus_url($input_paremiotipus);
        $paremiotipus = get_paremiotipus_display($input_paremiotipus);
        echo "<p>També us pot ser útil la pàgina del paremiotipus <a href='{$url}'>{$paremiotipus}</a>.";
    }

    exit;
}

/**
 * Returns an HTTP 500 page and exits.
 *
 * Only the global error handlers should call this. Other code should throw
 * exceptions and let the handlers render the error page.
 */
function return_500_and_exit(): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (http_response_code() !== 500) {
        http_response_code(500);
    }
    header('Cache-Control: no-cache, no-store, must-revalidate');

    readfile(__DIR__ . '/../docroot/500.html');

    exit;
}

/**
 * Installs the global error handlers for web requests.
 *
 * Uncaught exceptions and fatal errors are logged and rendered as a generic
 * HTTP 500 page, so no technical details are exposed to users. Only call this
 * for web entry points; CLI scripts should surface errors normally.
 */
function install_error_handlers(): void
{
    set_exception_handler(static function (Throwable $exception): never {
        error_log('Uncaught ' . $exception::class . ': ' . $exception->getMessage() . ' in ' . $exception->getFile() . ':' . $exception->getLine() . ' (URI: ' . get_request_uri() . ')');

        return_500_and_exit();
    });

    register_shutdown_function(static function (): void {
        $error = error_get_last();
        if ($error === null || ($error['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR)) === 0) {
            return;
        }

        error_log('Fatal error: ' . $error['message'] . ' in ' . $error['file'] . ':' . $error['line'] . ' (URI: ' . get_request_uri() . ')');

        if (!headers_sent()) {
            return_500_and_exit();
        }
    });
}

/**
 * Returns the total number of occurrences (modismes).
 */
function get_modisme_count(): int
{
    return get_cached_count('count:modisme', 'SELECT COUNT(1) FROM `00_PAREMIOTIPUS`');
}

/**
 * Returns the total number of distinct paremiotipus.
 */
function get_paremiotipus_count(): int
{
    return get_cached_count('count:paremiotipus', 'SELECT COUNT(1) FROM `paremiotipus_display`');
}

/**
 * Returns the total number of individual authors (informants).
 */
function get_informant_count(): int
{
    return get_cached_count('count:informant', 'SELECT COUNT(DISTINCT `AUTOR`) FROM `00_PAREMIOTIPUS`');
}

/**
 * Returns the total number of sources (fonts).
 */
function get_font_count(): int
{
    return get_cached_count('count:font', 'SELECT COUNT(1) FROM `00_FONTS`');
}

/**
 * Returns a random top $max paremiotipus from top 10000.
 *
 * The max parameter specifies the maximum number of top paremiotipus to consider.
 */
function get_random_top_paremiotipus(int $max = 10000): string
{
    // This is not a security-sensitive operation, so rand() is sufficient.
    // random_int() would require exception handling for a theoretically unreachable entropy failure.
    $random_index = rand(0, $max - 1);

    return cache_get("top_paremiotipus:{$random_index}", static function () use ($random_index): string {
        $random = db_query("SELECT `Paremiotipus` FROM `common_paremiotipus` ORDER BY `Compt` DESC LIMIT 1 OFFSET {$random_index}")->fetchColumn();
        if (!is_string($random)) {
            // If this is sample DB, try falling back to the first record.
            $random = db_query('SELECT `Paremiotipus` FROM `common_paremiotipus` LIMIT 1')->fetchColumn();
            if (!is_string($random)) {
                throw new RuntimeException('PCCD may have not been installed after importing a new database. Consider running `scripts/install.sh` or reading the docs.');
            }
        }

        return $random;
    });
}

/**
 * Returns all books by Víctor Pàmies.
 *
 * @return non-empty-list<Book> Array of Book objects.
 */
function get_books(): array
{
    return cache_get('list:llibres', static function (): array {
        $stmt = db_query('SELECT `Imatge`, `Títol`, `URL` FROM `00_OBRESVPR`');

        /** @var non-empty-list<Book> */
        return $stmt->fetchAll(PDO::FETCH_CLASS, Book::class);
    });
}

/**
 * Returns a random book by Víctor Pàmies.
 */
function get_random_book(): Book
{
    $books = get_books();

    return $books[array_rand($books)];
}

/**
 * Returns the latest database date from the data/db_date.txt file.
 */
function get_latest_db_date(): string
{
    $date = file_get_contents(__DIR__ . '/../data/db_date.txt');
    if ($date === false) {
        return '';
    }

    return trim($date);
}

/**
 * Returns the copyright notice.
 */
function get_copyright_notice(): string
{
    $year = '2020';
    if (preg_match('/\b\d{4}\b/', get_latest_db_date(), $matches) === 1) {
        $year .= '-' . $matches[0];
    }

    return "© Víctor Pàmies i Riudor, {$year}.";
}

/**
 * Returns the contents of an SVG icon, to inline in HTML.
 *
 * The name parameter specifies the file name without extension under docroot/img/icons.
 */
function inline_svg(string $name): string
{
    $contents = file_get_contents(__DIR__ . '/../docroot/img/icons/' . $name . '.svg');
    if ($contents === false) {
        throw new RuntimeException('SVG icon not found: ' . $name);
    }

    return $contents;
}
