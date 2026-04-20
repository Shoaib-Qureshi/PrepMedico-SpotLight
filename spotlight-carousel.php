<?php
/**
 * Plugin Name: PrepMedico Spotlight Carousel
 * Description: Display Instagram images filtered by hashtags from Google Sheets.
 * Version: 4.0.0
 * Author: Shoaib Qureshi - Tier2 Digital
 */

if (!defined('ABSPATH')) {
    exit;
}

// ==================== CONFIGURATION ====================
define('PREPMEDICO_SHEET_URL', 'https://docs.google.com/spreadsheets/d/e/2PACX-1vRN8yAE90kMCJQLx6Xm9ZkiYL2SPYzQjcDx51FpthNdCqHtBiFkxg8qcPORsC6DpjsP1PDiSu8-PqLU/pub?output=csv');

// Legacy named tag map — kept for backwards compatibility with existing shortcodes.
// New tags are discovered automatically from the sheet data.
$GLOBALS['prepmedico_allowed_tags'] = [
    'scfhs'                 => ['#SCFHS', '#scfhs'],
    'frcs'                  => ['#FRCS', '#frcs'],
    'frcopth'               => ['#FRCOphth', '#frcopth'],
    'frcsvasc'              => ['#FRCSVASC', '#FRCS_VASC', '#frcsvasc'],
    'frcsrapidreview'       => ['#FRCSRapidReview', '#FRCSRapidReviewLectureSeries'],
    'librarysubscription'   => ['#Library_Subscription', '#LibrarySubscription'],
    'mockviva'              => ['#Mock_viva', '#MockViva', '#mockviva'],
    '1on1mentoring'         => ['#1-1_mentoring', '#1-1mentoring', '#1on1mentoring'],
    'specialityweekendviva' => ['#SpecialityWeekendViva', '#SpecialityBasedWeekendVivaSessions'],
    'febs'                  => ['#FEBS'],
    'frcsrr'                => ['#FRCS_RR'],
    'frcsweekendviva'       => ['#FRCS_Weekend_Viva_Sessions'],
    'frcopthpart1written'   => ['#FRCOphth_Part_1_Written'],
    'frcopthpart2written'   => ['#FRCOphth_Part_2_Written'],
    'frcopthrefractioncert' => ['#FRCOphth_Refraction_Certificate'],
    'frcopthpart23viva'     => ['#FRCOphth_Part2_3_viva'],
];
// =======================================================

/**
 * Fetch and parse sheet data
 */
function prepmedico_fetch_data() {
    $cache_key = 'prepmedico_data_v6';
    $cached = get_transient($cache_key);

    if ($cached !== false) {
        return $cached;
    }

    $response = wp_remote_get(PREPMEDICO_SHEET_URL);

    if (is_wp_error($response)) {
        return [];
    }

    $body = wp_remote_retrieve_body($response);
    $rows = array_filter(explode("\n", $body));

    $data = [];
    $is_first = true;

    foreach ($rows as $row) {
        if ($is_first) {
            $is_first = false;
            continue;
        }

        $cols = str_getcsv($row);
        $img_link = isset($cols[0]) ? trim($cols[0]) : '';
        $tags = isset($cols[1]) ? trim($cols[1]) : '';

        if (empty($img_link) || strpos($img_link, 'drive.google.com') === false) {
            continue;
        }

        $image_url = $img_link;
        if (preg_match('/\/d\/([a-zA-Z0-9_-]+)/', $img_link, $matches)) {
            $file_id = $matches[1];
            $image_url = 'https://lh3.googleusercontent.com/d/' . $file_id . '=s1024';
        }

        $data[] = [
            'image' => $image_url,
            'tags'  => $tags,
        ];
    }

    set_transient($cache_key, $data, 3600);

    return $data;
}

/**
 * Discover all unique hashtags present in the sheet data.
 * Returns: [ 'normalizedkey' => '#OriginalHashtag', ... ]
 * e.g. [ 'frcopthpart1written' => '#FRCOphth_Part_1_Written', ... ]
 *
 * This drives dynamic shortcode registration — no code changes needed
 * when new tags appear in the sheet.
 */
function prepmedico_get_all_tags() {
    $cache_key = 'prepmedico_tags_v1';
    $cached = get_transient($cache_key);

    if ($cached !== false) {
        return $cached;
    }

    $data = prepmedico_fetch_data();
    $tag_map = [];

    foreach ($data as $item) {
        if (empty($item['tags'])) continue;

        $tokens = preg_split('/\s+/', trim($item['tags']));
        foreach ($tokens as $token) {
            $token = trim($token);
            if (strlen($token) < 2 || $token[0] !== '#') continue;

            // Normalize: strip # and all non-alphanumeric, lowercase
            $key = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', substr($token, 1)));
            if (empty($key)) continue;

            if (!isset($tag_map[$key])) {
                $tag_map[$key] = $token; // store first-seen casing as canonical form
            }
        }
    }

    set_transient($cache_key, $tag_map, 3600);

    return $tag_map;
}

/**
 * Get images filtered by tag key.
 *
 * Checks the legacy named-tag map first (backwards compat for existing shortcodes),
 * then falls back to dynamically discovered tags.
 * Uses exact-word matching to prevent #FRCOphth matching #FRCOphth_Part_1_Written.
 */
function prepmedico_get_images_by_tag($tag_key, $limit = 6) {
    $data = prepmedico_fetch_data();

    // --- Legacy path: use hardcoded multi-variant list ---
    $legacy_tags = $GLOBALS['prepmedico_allowed_tags'];
    if (isset($legacy_tags[$tag_key])) {
        $search_variants = array_map('strtolower', $legacy_tags[$tag_key]);
        $filtered = [];

        foreach ($data as $item) {
            $item_tags = array_map('strtolower', preg_split('/\s+/', trim($item['tags'])));
            foreach ($search_variants as $variant) {
                if (in_array($variant, $item_tags)) {
                    $filtered[] = $item['image'];
                    break;
                }
            }
        }

        $filtered = array_reverse($filtered);
        return array_slice($filtered, 0, $limit);
    }

    // --- Dynamic path: tag discovered from sheet data ---
    $all_tags = prepmedico_get_all_tags();
    if (!isset($all_tags[$tag_key])) {
        return [];
    }

    $search_tag = strtolower($all_tags[$tag_key]);
    $filtered = [];

    foreach ($data as $item) {
        $item_tags = array_map('strtolower', preg_split('/\s+/', trim($item['tags'])));
        if (in_array($search_tag, $item_tags)) {
            $filtered[] = $item['image'];
        }
    }

    $filtered = array_reverse($filtered);
    return array_slice($filtered, 0, $limit);
}

/**
 * Enqueue marquee styles (once per page)
 */
function prepmedico_enqueue_marquee_styles() {
    static $enqueued = false;
    if ($enqueued) return;
    $enqueued = true;

    echo '<style>
    /* ===== Marquee Container ===== */
    .pm-marquee-viewport {
        overflow: hidden;
        width: 100%;
        position: relative;
        cursor: grab;
    }

    .pm-marquee-viewport.is-dragging {
        cursor: grabbing;
    }

    .pm-marquee-track {
        display: flex;
        align-items: center;
        width: max-content;
        animation: pm-scroll var(--marquee-duration, 30s) linear infinite;
        will-change: transform;
    }

    /* Paused state — applied via JS on hover AND drag */
    .pm-marquee-track.is-paused {
        animation-play-state: paused !important;
    }

    @keyframes pm-scroll {
        0%   { transform: translateX(0); }
        100% { transform: translateX(-50%); }
    }

    /* ===== Card Styles ===== */
    .pm-marquee-card {
        flex: 0 0 auto;
        padding: 0 12px;
        box-sizing: border-box;
    }

    .pm-marquee-card img {
        display: block;
        width: 370px;
        height: 480px;
        object-fit: cover;
        border: 1px solid #E6E6E6;
        border-radius: 27.6px;
        pointer-events: none;
        user-select: none;
        -webkit-user-drag: none;
    }

    /* ===== Responsive card sizes ===== */
    @media (max-width: 1024px) {
        .pm-marquee-card img {
            width: 340px;
            height: 440px;
        }
    }

    @media (max-width: 767px) {
        .pm-marquee-card img {
            width: 300px;
            height: 400px;
            border-radius: 20px;
        }
        .pm-marquee-card {
            padding: 0 8px;
        }
    }

    @media (max-width: 479px) {
        .pm-marquee-card img {
            width: 270px;
            height: 340px;
            border-radius: 16px;
        }
        .pm-marquee-card {
            padding: 0 6px;
        }
    }
    </style>';
}

/**
 * Render marquee HTML
 */
function prepmedico_render_carousel($images, $id) {
    if (empty($images)) {
        return '';
    }

    // Duplicate the set until we have enough cards for a seamless loop
    $original = $images;
    while (count($images) < 20) {
        $images = array_merge($images, $original);
    }

    prepmedico_enqueue_marquee_styles();

    $uid = 'pm-marquee-' . esc_attr($id);
    $card_count = count($images);
    $duration = max(40, round($card_count / 2 * 12));

    ob_start();
    ?>
    <div class="pm-marquee-viewport" id="<?php echo $uid; ?>" style="--marquee-duration: <?php echo $duration; ?>s;">
        <div class="pm-marquee-track">
            <?php
            for ($loop = 0; $loop < 2; $loop++):
                foreach ($images as $url): ?>
                    <div class="pm-marquee-card">
                        <img src="<?php echo esc_url($url); ?>" alt="Content" loading="lazy">
                    </div>
                <?php endforeach;
            endfor;
            ?>
        </div>
    </div>
    <script>
    (function() {
        var el = document.getElementById('<?php echo $uid; ?>');
        if (!el) return;

        var track = el.querySelector('.pm-marquee-track');
        var startX = 0, isDragging = false;
        var currentTranslate = 0;
        var isHovering = false;

        function getTranslateX() {
            var style = window.getComputedStyle(track);
            var matrix = new DOMMatrix(style.transform);
            return matrix.m41;
        }

        /* ===== HOVER: pause / resume via class ===== */
        el.addEventListener('mouseenter', function() {
            isHovering = true;
            if (!isDragging) {
                track.classList.add('is-paused');
            }
        });

        el.addEventListener('mouseleave', function() {
            isHovering = false;
            if (!isDragging) {
                track.classList.remove('is-paused');
            }
        });

        /* ===== DRAG / TOUCH ===== */
        function onPointerDown(e) {
            isDragging = true;
            el.classList.add('is-dragging');
            startX = e.pageX || (e.touches ? e.touches[0].pageX : 0);
            currentTranslate = getTranslateX();
            track.style.animation = 'none';
            track.style.transform = 'translateX(' + currentTranslate + 'px)';
        }

        function onPointerMove(e) {
            if (!isDragging) return;
            e.preventDefault();
            var x = e.pageX || (e.touches ? e.touches[0].pageX : 0);
            var diff = x - startX;
            var newX = currentTranslate + diff;

            var halfWidth = track.scrollWidth / 2;
            if (newX > 0) newX -= halfWidth;
            if (newX < -halfWidth) newX += halfWidth;

            track.style.transform = 'translateX(' + newX + 'px)';
        }

        function onPointerUp() {
            if (!isDragging) return;
            isDragging = false;
            el.classList.remove('is-dragging');

            var current = getTranslateX();
            var halfWidth = track.scrollWidth / 2;
            var progress = Math.abs(current) / halfWidth;
            var totalDuration = parseFloat(el.style.getPropertyValue('--marquee-duration')) || 30;

            track.style.animation = 'none';
            track.offsetHeight;
            track.style.transform = '';
            track.style.animation = 'pm-scroll ' + totalDuration + 's linear infinite';
            track.style.animationDelay = '-' + (totalDuration * progress) + 's';

            if (isHovering) {
                track.classList.add('is-paused');
            } else {
                track.classList.remove('is-paused');
            }
        }

        el.addEventListener('mousedown', onPointerDown);
        window.addEventListener('mousemove', onPointerMove);
        window.addEventListener('mouseup', onPointerUp);

        el.addEventListener('touchstart', onPointerDown, { passive: true });
        el.addEventListener('touchmove', onPointerMove, { passive: false });
        el.addEventListener('touchend', onPointerUp);

        el.addEventListener('dragstart', function(e) { e.preventDefault(); });
    })();
    </script>
    <?php
    return ob_get_clean();
}

/**
 * All images carousel — [instagram_carousel limit="6"]
 */
add_shortcode('instagram_carousel', function($atts) {
    $atts = shortcode_atts(['limit' => 6], $atts);
    $data = prepmedico_fetch_data();

    $images = [];
    foreach ($data as $item) {
        $images[] = $item['image'];
    }

    $images = array_reverse($images);
    $images = array_slice($images, 0, intval($atts['limit']));

    return prepmedico_render_carousel($images, 'all-' . uniqid());
});

/**
 * Generic spotlight shortcode — [spotlight tag="FRCOphth_Part_1_Written" limit="6"]
 */
add_shortcode('spotlight', function($atts) {
    $atts = shortcode_atts(['tag' => '', 'limit' => 6], $atts);

    if (empty($atts['tag'])) {
        return '';
    }

    $tag_key = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $atts['tag']));
    $images = prepmedico_get_images_by_tag($tag_key, intval($atts['limit']));

    if (empty($images)) {
        return '';
    }

    return prepmedico_render_carousel($images, $tag_key . '-' . uniqid());
});

/**
 * Named shortcodes for legacy backwards compatibility.
 * These map human-readable names (spotlight-SCFHS) to normalized tag keys.
 */
$prepmedico_named_shortcodes = [
    'spotlight-SCFHS'                   => 'scfhs',
    'spotlight-FRCS'                    => 'frcs',
    'spotlight-FRCOphth'                => 'frcopth',
    'spotlight-FRCSVASC'                => 'frcsvasc',
    'spotlight-FRCSRapidReview'         => 'frcsrapidreview',
    'spotlight-LibrarySubscription'     => 'librarysubscription',
    'spotlight-MockViva'                => 'mockviva',
    'spotlight-1on1mentoring'           => '1on1mentoring',
    'spotlight-SpecialityWeekendViva'   => 'specialityweekendviva',
    'spotlight-FEBS'                    => 'febs',
    'spotlight-FRCS-RR'                 => 'frcsrr',
    'spotlight-FRCS-WeekendViva'        => 'frcsweekendviva',
    'spotlight-FRCOphth-Part1-Written'  => 'frcopthpart1written',
    'spotlight-FRCOphth-Part2-Written'  => 'frcopthpart2written',
    'spotlight-FRCOphth-Refraction'     => 'frcopthrefractioncert',
    'spotlight-FRCOphth-Part23-Viva'    => 'frcopthpart23viva',
];

foreach ($prepmedico_named_shortcodes as $shortcode => $tag_key) {
    add_shortcode($shortcode, function($atts) use ($tag_key) {
        $atts = shortcode_atts(['limit' => 6], $atts);
        $images = prepmedico_get_images_by_tag($tag_key, intval($atts['limit']));

        if (empty($images)) {
            return '';
        }

        return prepmedico_render_carousel($images, $tag_key . '-' . uniqid());
    });
}

/**
 * Dynamic shortcode registration — runs at init so all discovered tags
 * get a working shortcode automatically (e.g. [spotlight-frcopthpart1written]).
 * Only registers shortcodes not already registered via the named list above.
 */
add_action('init', function() {
    $discovered = prepmedico_get_all_tags();

    foreach ($discovered as $tag_key => $hashtag) {
        $shortcode_name = 'spotlight-' . $tag_key;
        if (!shortcode_exists($shortcode_name)) {
            add_shortcode($shortcode_name, function($atts) use ($tag_key) {
                $atts = shortcode_atts(['limit' => 6], $atts);
                $images = prepmedico_get_images_by_tag($tag_key, intval($atts['limit']));

                if (empty($images)) {
                    return '';
                }

                return prepmedico_render_carousel($images, $tag_key . '-' . uniqid());
            });
        }
    }
});

/**
 * Admin menu
 */
add_action('admin_menu', function() {
    add_options_page(
        'Spotlight Carousel',
        'Spotlight Carousel',
        'manage_options',
        'prepmedico-spotlight',
        'prepmedico_admin_page'
    );
});

function prepmedico_admin_page() {
    // Handle cache clear
    if (isset($_POST['clear_cache']) && check_admin_referer('prepmedico_clear_cache')) {
        delete_transient('prepmedico_data_v6');
        delete_transient('prepmedico_tags_v1');
        echo '<div class="notice notice-success"><p>Cache cleared! Tag list and image data will be refreshed on next page load.</p></div>';
    }

    // Fetch current discovered tags for the dynamic table
    $discovered_tags = prepmedico_get_all_tags();
    $legacy_tags = $GLOBALS['prepmedico_allowed_tags'];

    // Build full display list: merge legacy keys + discovered keys
    $all_display = [];

    // Add legacy named shortcodes
    global $prepmedico_named_shortcodes;
    foreach ($prepmedico_named_shortcodes as $shortcode => $tag_key) {
        $hashtag = '';
        if (isset($legacy_tags[$tag_key])) {
            $hashtag = implode(', ', $legacy_tags[$tag_key]);
        } elseif (isset($discovered_tags[$tag_key])) {
            $hashtag = $discovered_tags[$tag_key];
        }
        $all_display[$shortcode] = [
            'shortcode' => '[' . $shortcode . ']',
            'tag_key'   => $tag_key,
            'hashtag'   => $hashtag,
            'type'      => 'named',
        ];
    }

    // Add any dynamically discovered tags that don't have a named shortcode
    foreach ($discovered_tags as $tag_key => $hashtag) {
        $dynamic_name = 'spotlight-' . $tag_key;
        if (!isset($all_display[$dynamic_name])) {
            $all_display[$dynamic_name] = [
                'shortcode' => '[spotlight-' . $tag_key . ']',
                'tag_key'   => $tag_key,
                'hashtag'   => $hashtag,
                'type'      => 'dynamic',
            ];
        }
    }

    ?>
    <div class="wrap">
        <h1>PrepMedico Spotlight Carousel</h1>

        <div class="card" style="padding:20px; max-width:780px;">
            <h2>📋 Available Shortcodes</h2>
            <p style="color:#555;">Shortcodes are auto-generated from your Google Sheet data. New tags appear here automatically after clearing the cache.</p>
            <table class="widefat striped" style="margin-top:10px;">
                <thead>
                    <tr>
                        <th>Shortcode</th>
                        <th>Matches Hashtag</th>
                        <th style="width:80px;">Type</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code>[instagram_carousel]</code></td>
                        <td><em>All images</em></td>
                        <td>—</td>
                    </tr>
                    <?php foreach ($all_display as $entry): ?>
                    <tr>
                        <td>
                            <code><?php echo esc_html($entry['shortcode']); ?></code>
                        </td>
                        <td><?php echo esc_html($entry['hashtag']); ?></td>
                        <td>
                            <?php if ($entry['type'] === 'dynamic'): ?>
                                <span style="background:#e7f3ff;color:#0073aa;padding:2px 6px;border-radius:3px;font-size:11px;">Auto</span>
                            <?php else: ?>
                                <span style="background:#f0f0f0;color:#555;padding:2px 6px;border-radius:3px;font-size:11px;">Named</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td><code>[spotlight tag="Any_Tag_Name"]</code></td>
                        <td><em>Generic — works with any tag</em></td>
                        <td>—</td>
                    </tr>
                </tbody>
            </table>
            <p style="margin-top:8px;color:#777;font-size:12px;">
                You can add <code>limit="10"</code> to any shortcode, e.g. <code>[spotlight-SCFHS limit="10"]</code>
            </p>
        </div>

        <div class="card" style="padding:20px; max-width:780px; margin-top:20px;">
            <h2>🗑️ Clear Cache &amp; Refresh Tags</h2>
            <p>Image data and tag list are cached for 1 hour. Clear cache after updating your Google Sheet or adding new tags:</p>
            <form method="post">
                <?php wp_nonce_field('prepmedico_clear_cache'); ?>
                <input type="submit" name="clear_cache" class="button button-primary" value="Clear Cache &amp; Refresh Tag List">
            </form>
            <?php if (!empty($discovered_tags)): ?>
            <p style="margin-top:10px;color:#555;font-size:13px;">
                Currently <?php echo count($discovered_tags); ?> tag(s) discovered in sheet data.
            </p>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
