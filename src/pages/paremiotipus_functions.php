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

const MINIMUM_EXPLANATION_LENGTH = 5;

final readonly class ParemiotipusVariant
{
    private string $PAREMIOTIPUS;

    private string $AUTOR;

    private string $AUTORIA;

    private string $DIARI;

    private string $ARTICLE;

    private string $EDITORIAL;

    private string $ANY;

    private string $PAGINA;

    private string $LLOC;

    private string $EXPLICACIO;

    private string $EXPLICACIO2;

    private string $EXEMPLES;

    private string $SINONIM;

    private string $EQUIVALENT;

    private string $IDIOMA;

    private string $FONT;

    private string $ACCEPCIO;

    private string $ID_FONT;

    /**
     * Gets the paremiotipus ID.
     */
    public function getId(): string
    {
        return $this->PAREMIOTIPUS;
    }

    /**
     * Gets the year as an integer, or 0 if empty.
     */
    public function getYear(): int
    {
        return (int) $this->ANY;
    }

    /**
     * Gets the source id, for counting purposes.
     */
    public function getSourceId(): string
    {
        return $this->ID_FONT . $this->AUTOR . $this->DIARI;
    }

    /**
     * Renders a formatted citation.
     *
     * @param array<array-key, string> $editorials Array of editorial codes to names.
     * @param array<array-key, string> $fonts      Array of font IDs to names.
     */
    public function renderCitation(array $editorials, array $fonts): string
    {
        $citation = htmlspecialchars($this->AUTOR);

        $year = $this->getYear();
        if ($year !== 0) {
            $citation .= " ({$year})";
        }

        // Add colon separator after author/year, if we have additional content.
        if ($this->DIARI !== '' || $this->ARTICLE !== '') {
            $citation .= ':';
        }

        $editorial_name = $editorials[$this->EDITORIAL] ?? $this->EDITORIAL;

        // Add journal/diary name if different from editorial.
        if ($this->DIARI !== '' && $this->DIARI !== $editorial_name) {
            $diari = '<i>' . htmlspecialchars($this->DIARI) . '</i>';
            if ($this->ID_FONT !== '' && isset($fonts[$this->ID_FONT])) {
                $diari = '<a href="' . get_obra_url($this->ID_FONT) . '">' . $diari . '</a>';
            }
            $citation .= " {$diari}";
        }

        if ($this->ARTICLE !== '') {
            $citation .= ' ' . quote_unquoted(html_escape_and_link_urls($this->ARTICLE));
        }

        if ($this->PAGINA !== '') {
            $citation .= ', p. ' . htmlspecialchars($this->PAGINA);
        }

        if ($editorial_name !== '') {
            $citation .= '. ' . htmlspecialchars($editorial_name);
        }

        if ($this->ACCEPCIO !== '') {
            $citation .= ', accepció ' . htmlspecialchars($this->ACCEPCIO);
        }

        // Remove potentially introduced leading spaces and punctuation.
        $citation = ltrim($citation, ' :,.');

        if ($citation === '') {
            return '';
        }

        // End citation with a dot.
        $citation = rtrim($citation, '.') . '.';

        return '<div class="footer">' . $citation . '</div>';
    }

    /**
     * Returns the rendered body content of a paremiotipus entry, including explanation, examples, synonyms, etc.
     */
    public function renderBody(): string
    {
        $body_html = '';

        // Build explanation from combined explanation fields.
        $explanation = mb_ucfirst(prepare_field($this->EXPLICACIO . $this->EXPLICACIO2));

        // Do not print very short explanations as they are likely not meaningful.
        if (strlen($explanation) < MINIMUM_EXPLANATION_LENGTH) {
            $explanation = '';
        }

        // Add authorship information to explanation.
        if ($this->AUTORIA !== '') {
            $explanation .= ' De: ' . prepare_field($this->AUTORIA);
            $explanation = ltrim($explanation);
        }

        if ($explanation !== '') {
            $body_html .= "<div>{$explanation}</div>";
        }

        if ($this->EXEMPLES !== '') {
            $body_html .= '<div><i>' . mb_ucfirst(prepare_field($this->EXEMPLES)) . '</i></div>';
        }

        if ($this->SINONIM !== '') {
            $body_html .= '<div>Sinònim: ' . prepare_field($this->SINONIM) . '</div>';
        }

        if ($this->EQUIVALENT !== '') {
            $equivalent = prepare_field($this->EQUIVALENT);
            $idioma = get_idioma($this->IDIOMA);

            if ($idioma === '') {
                $body_html .= "<div>Equivalent: {$equivalent}</div>";
            } else {
                $iso_code = get_idioma_iso_code($this->IDIOMA);
                if ($iso_code !== '') {
                    $equivalent = "<span lang=\"{$iso_code}\">{$equivalent}</span>";
                }
                $body_html .= "<div>Equivalent en {$idioma}: {$equivalent}</div>";
            }
        }

        if ($this->LLOC !== '') {
            $body_html .= '<div>Lloc: ' . prepare_field($this->LLOC) . '</div>';
        }

        // Add source section (unless it is too short).
        if (strlen($this->FONT) > 1) {
            $body_html .= '<div>Font: ' . prepare_field($this->FONT) . '</div>';
        }

        return $body_html;
    }
}

final readonly class ParemiotipusImage
{
    public string $Identificador;

    public string $URL_ENLLAÇ;

    public string $AUTOR;

    public string $ANY;

    public string $DIARI;

    public string $ARTICLE;
}

/**
 * Returns a URL with some encoded characters if $input_url is a valid HTTP/HTTPS url, or an empty string otherwise.
 *
 * The input_url parameter specifies the URL to clean and validate.
 */
function get_clean_url(string $input_url): string
{
    $url = mb_trim($input_url);

    if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://')) {
        return '';
    }

    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return '';
    }

    // Encode a few characters.
    return str_replace(['&', '[', ']'], ['&amp;', '%5B', '%5D'], $url);
}

/**
 * Gets an array of unique variants, keyed by MODISME.
 *
 * The paremiotipus_id parameter specifies the paremiotipus ID to search for variants.
 *
 * @return array<array-key, non-empty-list<ParemiotipusVariant>> Array of variants grouped by MODISME.
 */
function get_recurrences_by_variant(string $paremiotipus_id): array
{
    $stmt = db_prepare('SELECT DISTINCT
        `MODISME`,
        `PAREMIOTIPUS`,
        `AUTOR`,
        `AUTORIA`,
        `DIARI`,
        `ARTICLE`,
        `EDITORIAL`,
        `ANY`,
        `PAGINA`,
        `LLOC`,
        `EXPLICACIO`,
        `EXPLICACIO2`,
        `EXEMPLES`,
        `SINONIM`,
        `EQUIVALENT`,
        `IDIOMA`,
        `FONT`,
        `ACCEPCIO`,
        `ID_FONT`
    FROM
        `00_PAREMIOTIPUS`
    WHERE
        `PAREMIOTIPUS` = :paremiotipus
    ORDER BY
        `MODISME`,
        ISNULL(`AUTOR`),
        `AUTOR`,
        `DIARI`,
        `ARTICLE`,
        `ANY`,
        `ID_FONT`,
        `PAGINA`,
        `SINONIM`,
        `IDIOMA`,
        `EQUIVALENT`,
        `LLOC`');
    $stmt->execute([':paremiotipus' => $paremiotipus_id]);

    return $stmt->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_CLASS, ParemiotipusVariant::class);
}

/**
 * Tries to get a paremiotipus from a modisme.
 *
 * The modisme parameter specifies the modisme to search for.
 */
function get_paremiotipus_by_modisme(string $modisme): string
{
    $stmt = db_prepare('SELECT `PAREMIOTIPUS` FROM `00_PAREMIOTIPUS` WHERE `MODISME` = :modisme LIMIT 1');
    $stmt->execute([':modisme' => $modisme]);

    $paremiotipus = $stmt->fetchColumn();

    return is_string($paremiotipus) ? $paremiotipus : '';
}

/**
 * Gets a list of ParemiotipusImage objects for a specific paremiotipus.
 *
 * The paremiotipus_id parameter specifies the paremiotipus ID to get images for.
 *
 * @return list<ParemiotipusImage> List of ParemiotipusImage objects.
 */
function get_paremiotipus_images(string $paremiotipus_id): array
{
    $stmt = db_prepare('SELECT
        `Identificador`,
        `URL_ENLLAÇ`,
        `AUTOR`,
        `ANY`,
        `DIARI`,
        `ARTICLE`
    FROM
        `00_IMATGES`
    WHERE
        `PAREMIOTIPUS` = :paremiotipus
    ORDER BY
        `Comptador` DESC');
    $stmt->execute([':paremiotipus' => $paremiotipus_id]);

    /** @var list<ParemiotipusImage> */
    return $stmt->fetchAll(PDO::FETCH_CLASS, ParemiotipusImage::class);
}

/**
 * Gets a list of Common Voice mp3 files for a specific paremiotipus.
 *
 * The paremiotipus_id parameter specifies the paremiotipus ID to get mp3 files for.
 *
 * @return list<string> List of mp3 file names.
 */
function get_cv_files(string $paremiotipus_id): array
{
    $stmt = db_prepare('SELECT `file` FROM `commonvoice` WHERE `paremiotipus` = :paremiotipus');
    $stmt->execute([':paremiotipus' => $paremiotipus_id]);

    /** @var list<string> */
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Tries to get the best match of paremiotipus by searching a modisme.
 *
 * The input_modisme parameter specifies the paremiotipus/modisme to search.
 */
function get_paremiotipus_best_match(string $input_modisme): string
{
    // We do not want to avoid words here.
    $modisme = trim($input_modisme, '-');
    $modisme = str_replace(' -', ' ', $modisme);
    $modisme = trim($modisme);

    $paremiotipus = false;
    $modisme = normalize_search($modisme, SearchMode::CONTAINS);
    if ($modisme !== '') {
        $stmt = db_prepare('SELECT
            `PAREMIOTIPUS`
        FROM
            `00_PAREMIOTIPUS`
        WHERE
            MATCH(`PAREMIOTIPUS`, `MODISME`) AGAINST (? IN BOOLEAN MODE)
        ORDER BY
            LENGTH(`PAREMIOTIPUS`)
        LIMIT
            1');

        try {
            $stmt->execute([$modisme]);
        } catch (Exception $e) {
            error_log("Error: modisme '{$modisme}' not found: " . $e->getMessage());

            return '';
        }

        $paremiotipus = $stmt->fetchColumn();
    }

    return is_string($paremiotipus) ? $paremiotipus : '';
}

/**
 * Tries to redirect to a valid paremiotipus page, and exits if a match is found.
 *
 * The input_paremiotipus parameter specifies the paremiotipus to validate and redirect if possible.
 */
function try_to_redirect_to_valid_paremiotipus_and_exit_if_found(string $input_paremiotipus): void
{
    $paremiotipus = trim($input_paremiotipus);

    // Do nothing if the provided paremiotipus was empty.
    if ($paremiotipus === '') {
        return;
    }

    // Try to get the paremiotipus from the modisme.
    $paremiotipus_match = get_paremiotipus_by_modisme($paremiotipus);
    if ($paremiotipus_match !== '') {
        // Redirect to an existing page.
        header('Location: ' . get_paremiotipus_url($paremiotipus_match), response_code: 301);

        exit;
    }
}

/**
 * Generates the HTML block for Common Voice and sets og:audio meta tag if at least one file exists.
 *
 * The paremiotipus_id parameter specifies the paremiotipus ID to get Common Voice files for.
 */
function render_common_voice_and_set_og_tags(string $paremiotipus_id): string
{
    $commonvoice_content_html = '';
    foreach (get_cv_files($paremiotipus_id) as $mp3_file) {
        // Set OG audio file. Only the last one set will be used if it overwrites.
        PageRenderer::setOgAudioUrl(BASE_URL . "/mp3/{$mp3_file}");

        $commonvoice_content_html .= '<a class="audio" href="/mp3/' . $mp3_file . '" role="button" aria-label="Reprodueix">';
        $commonvoice_content_html .= '<audio preload="none" src="/mp3/' . $mp3_file . '"></audio>';
        $commonvoice_content_html .= inline_svg('play');
        $commonvoice_content_html .= '</a>';
    }

    if ($commonvoice_content_html === '') {
        // No Common Voice content.
        return '';
    }

    $block_html = '<div id="commonvoice" class="bloc text-balance text-break" title="Reprodueix un enregistrament">';
    $block_html .= $commonvoice_content_html;
    $block_html .= '<p><a href="https://commonvoice.mozilla.org/ca">';
    $block_html .= '<img title="Projecte Common Voice" alt="Logo Common Voice" width="100" height="25" src="/img/logo-commonvoice.svg"></a></p>';
    $block_html .= '</div>';

    return $block_html;
}

/**
 * Generates the HTML block for images and sets og:image meta tag if at least one image exists.
 *
 * The paremiotipus_id parameter specifies the paremiotipus ID to get images for.
 * The alt_text parameter specifies the alt text for the images.
 */
function render_paremiotipus_images_and_set_og_tags(string $paremiotipus_id, string $alt_text): string
{
    $images_content_html = '';
    foreach (get_paremiotipus_images($paremiotipus_id) as $image) {
        $is_first_processed_image = $images_content_html === '';
        if ($is_first_processed_image) {
            // Use the newest image as meta image.
            PageRenderer::setMetaImage(BASE_URL . '/img/imatges/' . rawurlencode($image->Identificador));
        }

        $image_tag = render_image_tags(
            file_name: $image->Identificador,
            path: '/img/imatges/',
            alt_text: $alt_text,
            preload: $is_first_processed_image,
            preload_media: BREAKPOINT_LG
        );

        $image_link_url = get_clean_url($image->URL_ENLLAÇ);
        if ($image_link_url !== '') {
            $image_tag = '<a href="' . $image_link_url . '">' . $image_tag . '</a>';
        }

        $image_caption = render_image_caption(
            autor: $image->AUTOR,
            any: $image->ANY,
            diari: $image->DIARI,
            article: $image->ARTICLE,
            link: $image_link_url
        );

        $images_content_html .= '<div class="bloc bloc-image text-break">';
        $images_content_html .= '<figure>';
        $images_content_html .= $image_tag;
        $images_content_html .= $image_caption;
        $images_content_html .= '</figure>';
        $images_content_html .= '</div>';
    }

    if ($images_content_html === '') {
        // If there are no images, generate an OG image with text.
        PageRenderer::setMetaImage(BASE_URL . '/og/' . name_to_slug($paremiotipus_id) . '.png');
        PageRenderer::setTwitterCardType(TwitterCardType::SUMMARY_LARGE_IMAGE);

        return '';
    }

    return '<div id="imatges">' . $images_content_html . '</div>';
}

/**
 * Generates the HTML for an image caption, if there is input.
 *
 * The autor parameter specifies the author of the image.
 * The any parameter specifies the year of the image.
 * The diari parameter specifies the diary or publication.
 * The article parameter specifies the article title.
 * The link parameter specifies the link to the article or image.
 */
function render_image_caption(string $autor, string $any, string $diari, string $article, string $link): string
{
    $image_caption = htmlspecialchars($autor);

    if ($any !== '' && $any !== '0') {
        $image_caption .= ' (' . $any . ')';
    }

    if ($diari !== '' && $diari !== $autor) {
        $diari_html = htmlspecialchars($diari);
        if ($link !== '' && $article === '') {
            $diari_html = '<a href="' . $link . '" class="external" target="_blank" rel="noopener">' . $diari_html . '</a>';
        }
        $image_caption .= ": <em>{$diari_html}</em>";
    }

    if ($article !== '') {
        if (str_contains($article, 'http')) {
            $article_html = html_escape_and_link_urls($article);
        } else {
            $article_html = htmlspecialchars($article);
            if ($link !== '') {
                $article_html = '<a href="' . $link . '" class="external" target="_blank" rel="noopener">' . $article_html . '</a>';
            }
        }
        $image_caption .= ' ' . quote_unquoted($article_html);
    }

    // Remove potentially introduced leading spaces and punctuation.
    $image_caption = ltrim($image_caption, ' :');

    if ($image_caption === '') {
        return '';
    }

    return '<figcaption class="small">' . $image_caption . '</figcaption>';
}

/**
 * Gets the HTML text quoted with guillemets, unless they are already quoted.
 */
function quote_unquoted(string $text): string
{
    $trimmed_text = trim($text);
    $plain_text = trim(strip_tags($trimmed_text));
    if (str_starts_with($plain_text, '«')) {
        return $trimmed_text;
    }

    return '«' . $trimmed_text . '»';
}

/**
 * Gets the language name of the translation from the database table.
 *
 * The key parameter specifies the column key to extract the language name from.
 */
function get_language_name_from_column(string $key): string
{
    return mb_strtolower(str_replace('EQ_', '', $key));
}

/**
 * Gets the multilingüe translations, if they exist.
 *
 * The paremiotipus_id parameter specifies the paremiotipus ID to get translations for.
 *
 * @return array<string, non-empty-string> Array of translations keyed by language.
 */
function get_paremiotipus_translations(string $paremiotipus_id): array
{
    $stmt = db_prepare('SELECT * FROM `RML` WHERE `PAREMIOTIPUS` = :paremiotipus');
    $stmt->execute([':paremiotipus' => $paremiotipus_id]);

    $translations = [];

    // The application connection fetches strings, including empty strings for NULL.
    /** @var list<array<string, string>> $records */
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($records as $translation) {
        foreach ($translation as $key => $value) {
            if (str_starts_with($key, 'EQ_') && $value !== '') {
                $translations[get_language_name_from_column($key)] = $value;
            }
        }
    }

    return $translations;
}

/**
 * Returns rendered multilingüe translations, or an empty string if they do not exist.
 *
 * The paremiotipus_id parameter specifies the paremiotipus ID to render translations for.
 */
function render_paremiotipus_translations(string $paremiotipus_id): string
{
    $translations = get_paremiotipus_translations($paremiotipus_id);
    // Sort translations by language name.
    // FIXME: ideally, use Collator for handling UTF-8. But let's not increase the number of runtime dependencies now.
    ksort($translations);

    $translations_array = [];
    foreach ($translations as $language => $translation) {
        $iso_code = get_idioma_iso_code_from_name($language);
        if ($iso_code !== '') {
            $translation = '<span lang="' . $iso_code . '">' . $translation . '</span>';
        }
        $translations_array[] = mb_ucfirst($language) . ': ' . $translation;
    }

    return implode('<br>', $translations_array);
}

/**
 * Returns the rendered multilingüe toggle button HTML code.
 */
function render_paremiotipus_translations_button(): string
{
    return '<button hidden type="button" id="toggle-translations" title="Mostra el refranyer multilingüe" aria-label="Mostra el refranyer multilingüe">' . inline_svg('translations') . '</button>';
}

/**
 * Returns the rendered share icons HTML code.
 *
 * The share_url parameter specifies the URL to share.
 * The title parameter specifies the title to use in sharing.
 */
function render_share_icons(string $share_url, string $title): string
{
    $output = '<div class="share-wrapper">';
    $output .= '<button type="button" id="share">Comparteix ' . inline_svg('share') . '</button>';
    $output .= '<div class="share-icons" hidden>';
    $output .= '<span class="close" role="button" tabindex="0" aria-label="Tanca">' . inline_svg('close') . '</span>';
    $output .= '<a class="share-icon facebook" href="https://www.facebook.com/sharer/sharer.php?u=' . $share_url . '" target="_blank" rel="noopener"><span class="share-image">' . inline_svg('facebook') . '</span><span class="share-title">Facebook</span></a>';
    $output .= '<a class="share-icon twitter" href="https://x.com/intent/post?url=' . $share_url . '" target="_blank" rel="noopener"><span class="share-image">' . inline_svg('twitter') . '</span><span class="share-title">Twitter</span></a>';
    $output .= '<a class="share-icon whatsapp" href="https://api.whatsapp.com/send?text=' . $share_url . '" target="_blank" rel="noopener"><span class="share-image">' . inline_svg('whatsapp') . '</span><span class="share-title">WhatsApp</span></a>';
    $output .= '<a class="share-icon telegram" href="https://t.me/share/?url=' . $share_url . '" target="_blank" rel="noopener"><span class="share-image">' . inline_svg('telegram') . '</span><span class="share-title">Telegram</span></a>';
    $output .= '<a class="share-icon email" href="mailto:?subject=' . rawurlencode($title) . '&amp;body=' . $share_url . '"><span class="share-image">' . inline_svg('email') . '</span><span class="share-title">Correu</span></a>';
    $output .= '<a class="share-icon copy" href="#"><span class="share-image">' . inline_svg('copy') . '</span><span class="share-title">Enllaç</span></a>';
    $output .= '</div></div>';

    return $output;
}
