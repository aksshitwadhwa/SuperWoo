<?php
defined('ABSPATH') || exit;

/**
 * Per-product content blocks for an Elementor single-product template.
 *
 * SuperWoo stores the data (benefits, ingredients, tags…) and renders small
 * shortcodes; the page layout itself lives in Elementor. Nothing here changes
 * the page unless a template places these shortcodes, or the add-to-cart
 * widget carries the `superwoo-pdp-buy` CSS class.
 */
class SuperWoo_Product_Content {
    const META = '_superwoo_pdp';
    const OPTION = 'superwoo_product_content';

    /** key => [label, type, help] */
    public static function fields() {
        return [
            'title' => [__('Short title', 'superwoo'), 'text', __('Big heading on the page. Empty: the product name.', 'superwoo')],
            'eyebrow' => [__('Line above the title', 'superwoo'), 'text', __('e.g. Heart wellness · 60 vegetarian capsules', 'superwoo')],
            'subtitle' => [__('Subtitle', 'superwoo'), 'textarea', __('One or two sentences under the title. Empty: the short description.', 'superwoo')],
            'unit_name' => [__('Unit name', 'superwoo'), 'text', __('e.g. bottle. Shows "₹750 / bottle" with each pack\'s unit count.', 'superwoo')],
            'tags' => [__('Tags', 'superwoo'), 'lines', __('One per line, e.g. Gluten free', 'superwoo')],
            'disclaimer' => [__('Disclaimer', 'superwoo'), 'text', __('e.g. Health supplement. Not for medical use.', 'superwoo')],
            'benefits_heading' => [__('Benefits heading', 'superwoo'), 'text', __('e.g. Everyday support for heart wellness', 'superwoo')],
            'benefits_intro' => [__('Benefits intro', 'superwoo'), 'textarea', ''],
            'benefits' => [__('Benefit cards', 'superwoo'), 'lines', __('One per line: Title | short sentence', 'superwoo')],
            'ingredients_heading' => [__('Ingredients heading', 'superwoo'), 'text', __('e.g. What\'s in each capsule', 'superwoo')],
            'ingredients_intro' => [__('Ingredients intro', 'superwoo'), 'textarea', ''],
            'ingredients_highlight' => [__('Ingredients highlight', 'superwoo'), 'text', __('e.g. 500 mg', 'superwoo')],
            'ingredients_highlight_label' => [__('Highlight label', 'superwoo'), 'text', __('e.g. total active ingredients per capsule', 'superwoo')],
            'ingredients' => [__('Ingredients', 'superwoo'), 'lines', __('One per line: Name | note | dose (note and dose optional)', 'superwoo')],
            'how_to_highlight' => [__('How to use highlight', 'superwoo'), 'text', __('e.g. 1 × 2. The text comes from the How to Use box.', 'superwoo')],
            'specs' => [__('Product specs', 'superwoo'), 'html', ''],
            'cautions_title' => [__('Cautions heading', 'superwoo'), 'text', __('Empty: Who should check with a doctor first?', 'superwoo')],
            'cautions' => [__('Cautions', 'superwoo'), 'html', ''],
        ];
    }

    public static function settings() {
        $saved = get_option(self::OPTION, []);
        return wp_parse_args(is_array($saved) ? $saved : [], [
            'shipping_title' => __('Shipping & returns', 'superwoo'),
            'shipping_text' => '',
        ]);
    }

    public function hooks() {
        add_action('add_meta_boxes', [$this, 'add_meta_box']);
        add_action('save_post_product', [$this, 'save_product_fields']);
        add_action('woocommerce_product_after_variable_attributes', [$this, 'variation_fields'], 20, 3);
        add_action('woocommerce_save_product_variation', [$this, 'save_variation_fields'], 20, 2);
        add_filter('woocommerce_available_variation', [$this, 'add_pack_data'], 20, 3);
        add_action('admin_menu', [$this, 'admin_menu'], 30);
        add_action('admin_post_superwoo_save_product_content', [$this, 'save_settings']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets'], 30);

        foreach (['heading', 'price', 'tags', 'benefits', 'ingredients', 'howto', 'accordion', 'reviews', 'related', 'description', 'sticky'] as $block) {
            add_shortcode('superwoo_pdp_' . $block, [$this, 'shortcode_' . $block]);
        }
    }

    public function enqueue_assets() {
        if (!function_exists('is_product') || !is_product()) {
            return;
        }
        self::enqueue();
    }

    /** Styles/scripts for the blocks; safe to call late (prints in the footer). */
    public static function enqueue() {
        if (wp_style_is('superwoo-product-content', 'enqueued')) {
            return;
        }
        $css = SUPERWOO_PATH . 'public/css/product-content.css';
        $js = SUPERWOO_PATH . 'public/js/product-content.js';
        wp_enqueue_style('superwoo-pdp-fonts', 'https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&family=Inter:wght@400;500;600&display=swap', [], null);
        wp_enqueue_style('superwoo-product-content', SUPERWOO_URL . 'public/css/product-content.css', [], SUPERWOO_VERSION . '.' . filemtime($css));
        wp_enqueue_script('superwoo-product-content', SUPERWOO_URL . 'public/js/product-content.js', ['jquery'], SUPERWOO_VERSION . '.' . filemtime($js), true);
        wp_localize_script('superwoo-product-content', 'SuperWooPdp', [
            'currency' => [
                'symbol' => html_entity_decode(get_woocommerce_currency_symbol()),
                'decimals' => wc_get_price_decimals(),
                'thousand' => wc_get_price_thousand_separator(),
                'decimal' => wc_get_price_decimal_separator(),
                'position' => get_option('woocommerce_currency_pos', 'left'),
            ],
            'i18n' => [
                'save' => __('Save %s%%', 'superwoo'),
                'perUnit' => __('%1$s per %2$s', 'superwoo'),
            ],
        ]);
    }

    /* ---------------------------------------------------------------- */
    /* Data helpers (pure where possible, for tests)                     */
    /* ---------------------------------------------------------------- */

    public static function values($product_id) {
        $saved = get_post_meta($product_id, self::META, true);
        $saved = is_array($saved) ? $saved : [];
        $values = [];
        foreach (array_keys(self::fields()) as $key) {
            $values[$key] = isset($saved[$key]) ? (string) $saved[$key] : '';
        }
        return $values;
    }

    public static function lines($text) {
        $lines = preg_split('/\r\n|\r|\n/', (string) $text);
        return array_values(array_filter(array_map('trim', $lines), static function ($line) {
            return '' !== $line;
        }));
    }

    /** "Title | text" rows. */
    public static function benefit_rows($text) {
        $items = [];
        foreach (self::lines($text) as $line) {
            $cells = array_map('trim', explode('|', $line, 2));
            if ('' !== $cells[0]) {
                $items[] = ['title' => $cells[0], 'text' => $cells[1] ?? ''];
            }
        }
        return $items;
    }

    /** "Name | note | dose" or "Name | dose" (a dose-like second cell). */
    public static function ingredient_rows($text) {
        $items = [];
        foreach (self::lines($text) as $line) {
            $cells = array_map('trim', explode('|', $line));
            $name = $cells[0] ?? '';
            if ('' === $name) {
                continue;
            }
            $note = '';
            $dose = '';
            if (count($cells) >= 3) {
                $note = $cells[1];
                $dose = $cells[2];
            } elseif (2 === count($cells)) {
                if (preg_match('/^[\d.,]+\s*(mg|g|mcg|µg|iu|ml|%|kg)\b/iu', $cells[1])) {
                    $dose = $cells[1];
                } else {
                    $note = $cells[1];
                }
            }
            $items[] = ['name' => $name, 'note' => $note, 'dose' => $dose];
        }
        return $items;
    }

    public static function save_percent($price, $regular) {
        $price = (float) $price;
        $regular = (float) $regular;
        if ($regular <= 0 || $price <= 0 || $price >= $regular) {
            return 0;
        }
        return (int) round((1 - $price / $regular) * 100);
    }

    private static function product_from_atts($atts) {
        $atts = shortcode_atts(['id' => 0], $atts);
        $id = absint($atts['id']);
        if (!$id) {
            global $product;
            if ($product instanceof WC_Product) {
                return $product;
            }
            $id = get_the_ID();
        }
        $found = $id ? wc_get_product($id) : null;
        return $found instanceof WC_Product ? $found : null;
    }

    /** Default or cheapest purchasable variation price for the initial view. */
    public static function initial_price(WC_Product $product) {
        if ($product->is_type('variable')) {
            $defaults = $product->get_default_attributes();
            $chosen = null;
            foreach ($product->get_children() as $child_id) {
                $variation = wc_get_product($child_id);
                if (!$variation instanceof WC_Product_Variation || !$variation->is_purchasable() || !$variation->is_in_stock()) {
                    continue;
                }
                if (!empty($defaults)) {
                    $matches = true;
                    foreach ($defaults as $attr => $value) {
                        $current = (string) $variation->get_attribute($attr);
                        if ('' !== $current && sanitize_title($current) !== sanitize_title($value)) {
                            $matches = false;
                            break;
                        }
                    }
                    if ($matches) {
                        $chosen = $variation;
                        break;
                    }
                }
                if (null === $chosen || (float) $variation->get_price() < (float) $chosen->get_price()) {
                    $chosen = $variation;
                }
            }
            if ($chosen) {
                return [
                    'price' => (float) wc_get_price_to_display($chosen),
                    'regular' => (float) wc_get_price_to_display($chosen, ['price' => $chosen->get_regular_price()]),
                    'units' => (int) $chosen->get_meta('_superwoo_pack_units'),
                ];
            }
        }
        return [
            'price' => (float) wc_get_price_to_display($product),
            'regular' => (float) wc_get_price_to_display($product, ['price' => $product->get_regular_price()]),
            'units' => 0,
        ];
    }

    public function add_pack_data($data, $product, $variation) {
        if (!$variation instanceof WC_Product || !$product instanceof WC_Product) {
            return $data;
        }
        $data['superwoo_pack'] = [
            'units' => max(0, (int) $variation->get_meta('_superwoo_pack_units')),
            'label' => (string) $variation->get_meta('_superwoo_pack_label'),
            'tag' => (string) $variation->get_meta('_superwoo_pack_tag'),
            'unit_name' => self::values($product->get_id())['unit_name'],
        ];
        return $data;
    }

    /* ---------------------------------------------------------------- */
    /* Shortcodes                                                        */
    /* ---------------------------------------------------------------- */

    public function shortcode_heading($atts) {
        $product = self::product_from_atts($atts);
        if (!$product) {
            return '';
        }
        self::enqueue();
        $v = self::values($product->get_id());
        $title = '' !== $v['title'] ? $v['title'] : $product->get_name();
        $subtitle = '' !== $v['subtitle'] ? $v['subtitle'] : wp_strip_all_tags((string) $product->get_short_description());
        $count = (int) $product->get_review_count();
        ob_start();
        ?>
        <div class="swpdp-heading">
            <?php if ('' !== $v['eyebrow']) : ?><span class="swpdp-eyebrow"><?php echo esc_html($v['eyebrow']); ?></span><?php endif; ?>
            <h1 class="swpdp-title product_title entry-title"><?php echo esc_html($title); ?></h1>
            <?php if ('' !== $subtitle) : ?><p class="swpdp-subtitle"><?php echo esc_html($subtitle); ?></p><?php endif; ?>
            <?php if ($count > 0) : ?>
                <a class="swpdp-rating" href="#reviews"><?php echo wp_kses_post(wc_get_rating_html($product->get_average_rating(), $count)); ?><span><?php echo esc_html(sprintf(_n('%s review', '%s reviews', $count, 'superwoo'), number_format_i18n($count))); ?></span></a>
            <?php elseif ($product->get_reviews_allowed()) : ?>
                <a class="swpdp-rating swpdp-rating--empty" href="#reviews"><?php esc_html_e('No reviews yet — be the first to review', 'superwoo'); ?></a>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_price($atts) {
        $product = self::product_from_atts($atts);
        if (!$product) {
            return '';
        }
        self::enqueue();
        $v = self::values($product->get_id());
        $p = self::initial_price($product);
        $save = self::save_percent($p['price'], $p['regular']);
        $per = ($p['units'] > 1 && '' !== $v['unit_name']) ? $p['price'] / $p['units'] : 0;
        ob_start();
        ?>
        <div class="swpdp-price" data-swpdp-price data-price="<?php echo esc_attr($p['price']); ?>" data-regular="<?php echo esc_attr($p['regular']); ?>" data-units="<?php echo esc_attr($p['units']); ?>" data-unit-name="<?php echo esc_attr($v['unit_name']); ?>">
            <span class="swpdp-price__current" data-swpdp-current><?php echo wp_kses_post(wc_price($p['price'])); ?></span>
            <s class="swpdp-price__regular" data-swpdp-regular <?php echo $p['regular'] > $p['price'] ? '' : 'hidden'; ?>><?php echo wp_kses_post(wc_price($p['regular'])); ?></s>
            <span class="swpdp-price__save" data-swpdp-save <?php echo $save ? '' : 'hidden'; ?>><?php echo esc_html(sprintf(__('Save %s%%', 'superwoo'), $save)); ?></span>
            <span class="swpdp-price__unit" data-swpdp-unit <?php echo $per ? '' : 'hidden'; ?>><?php echo $per ? wp_kses_post(sprintf(__('%1$s per %2$s', 'superwoo'), wc_price($per), esc_html($v['unit_name']))) : ''; ?></span>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_tags($atts) {
        $product = self::product_from_atts($atts);
        if (!$product) {
            return '';
        }
        self::enqueue();
        $v = self::values($product->get_id());
        $tags = self::lines($v['tags']);
        if (empty($tags) && '' === $v['disclaimer']) {
            return '';
        }
        ob_start();
        ?>
        <div class="swpdp-tags-wrap">
            <?php if ($tags) : ?>
                <ul class="swpdp-tags"><?php foreach ($tags as $tag) : ?><li><?php echo esc_html($tag); ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <?php if ('' !== $v['disclaimer']) : ?><p class="swpdp-disclaimer"><?php echo esc_html($v['disclaimer']); ?></p><?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_benefits($atts) {
        $product = self::product_from_atts($atts);
        if (!$product) {
            return '';
        }
        self::enqueue();
        $v = self::values($product->get_id());
        $items = self::benefit_rows($v['benefits']);
        if (empty($items) && function_exists('get_the_terms')) {
            // Products not filled in yet keep their existing benefit tags.
            $terms = get_the_terms($product->get_id(), 'product_benefit');
            if (is_array($terms)) {
                foreach ($terms as $term) {
                    $items[] = ['title' => $term->name, 'text' => wp_strip_all_tags((string) $term->description)];
                }
            }
        }
        if (empty($items)) {
            return '';
        }
        ob_start();
        ?>
        <section class="swpdp-benefits" aria-labelledby="swpdp-benefits-title">
            <h2 id="swpdp-benefits-title" class="swpdp-h2"><?php echo esc_html('' !== $v['benefits_heading'] ? $v['benefits_heading'] : __('Key benefits', 'superwoo')); ?></h2>
            <?php if ('' !== $v['benefits_intro']) : ?><p class="swpdp-lead"><?php echo esc_html($v['benefits_intro']); ?></p><?php endif; ?>
            <div class="swpdp-benefits__grid">
                <?php foreach ($items as $i => $item) : ?>
                    <div class="swpdp-benefit">
                        <span class="swpdp-benefit__n" aria-hidden="true"><?php echo esc_html(str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT)); ?></span>
                        <h3 class="swpdp-benefit__title"><?php echo esc_html($item['title']); ?></h3>
                        <?php if ('' !== $item['text']) : ?><p class="swpdp-benefit__text"><?php echo esc_html($item['text']); ?></p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }

    public function shortcode_ingredients($atts) {
        $product = self::product_from_atts($atts);
        if (!$product) {
            return '';
        }
        self::enqueue();
        $v = self::values($product->get_id());
        $items = self::ingredient_rows($v['ingredients']);
        if (empty($items)) {
            return '';
        }
        ob_start();
        ?>
        <section class="swpdp-ingredients" aria-labelledby="swpdp-ingredients-title">
            <div class="swpdp-ingredients__intro">
                <h2 id="swpdp-ingredients-title" class="swpdp-h2"><?php echo esc_html('' !== $v['ingredients_heading'] ? $v['ingredients_heading'] : __('Key ingredients', 'superwoo')); ?></h2>
                <?php if ('' !== $v['ingredients_intro']) : ?><p><?php echo esc_html($v['ingredients_intro']); ?></p><?php endif; ?>
                <?php if ('' !== $v['ingredients_highlight']) : ?>
                    <span class="swpdp-ingredients__big"><?php echo esc_html($v['ingredients_highlight']); ?></span>
                    <?php if ('' !== $v['ingredients_highlight_label']) : ?><span class="swpdp-ingredients__big-label"><?php echo esc_html($v['ingredients_highlight_label']); ?></span><?php endif; ?>
                <?php endif; ?>
            </div>
            <ul class="swpdp-ingredients__list">
                <?php foreach ($items as $item) : ?>
                    <li>
                        <span class="swpdp-ingredient__text">
                            <span class="swpdp-ingredient__name"><?php echo esc_html($item['name']); ?></span>
                            <?php if ('' !== $item['note']) : ?><span class="swpdp-ingredient__note"><?php echo esc_html($item['note']); ?></span><?php endif; ?>
                        </span>
                        <?php if ('' !== $item['dose']) : ?><span class="swpdp-ingredient__dose"><?php echo esc_html($item['dose']); ?></span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php
        return ob_get_clean();
    }

    public function shortcode_howto($atts) {
        $product = self::product_from_atts($atts);
        if (!$product) {
            return '';
        }
        self::enqueue();
        $v = self::values($product->get_id());
        $html = (string) get_post_meta($product->get_id(), 'product_how_to_use', true);
        if ('' === trim(wp_strip_all_tags($html)) && '' === $v['how_to_highlight']) {
            return '';
        }
        ob_start();
        ?>
        <div class="swpdp-howto">
            <h2 class="swpdp-h2"><?php esc_html_e('How to use', 'superwoo'); ?></h2>
            <div class="swpdp-howto__card">
                <?php if ('' !== $v['how_to_highlight']) : ?><span class="swpdp-howto__big"><?php echo esc_html($v['how_to_highlight']); ?></span><?php endif; ?>
                <div class="swpdp-howto__text swpdp-prose"><?php echo wp_kses_post(wpautop($html)); ?></div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_accordion($atts) {
        $product = self::product_from_atts($atts);
        if (!$product) {
            return '';
        }
        self::enqueue();
        $v = self::values($product->get_id());
        $s = self::settings();
        $items = [];
        if ('' !== trim(wp_strip_all_tags($v['specs']))) {
            $items[] = [__('Product specs', 'superwoo'), $v['specs']];
        }
        if ('' !== trim(wp_strip_all_tags((string) $s['shipping_text']))) {
            $items[] = [$s['shipping_title'], $s['shipping_text']];
        }
        if ('' !== trim(wp_strip_all_tags($v['cautions']))) {
            $items[] = ['' !== $v['cautions_title'] ? $v['cautions_title'] : __('Who should check with a doctor first?', 'superwoo'), $v['cautions']];
        }
        $faqs = get_post_meta($product->get_id(), 'product_faqs', true);
        if (is_array($faqs)) {
            foreach ($faqs as $faq) {
                if (!empty($faq['question'])) {
                    $items[] = [(string) $faq['question'], (string) ($faq['answer'] ?? '')];
                }
            }
        }
        if (empty($items)) {
            return '';
        }
        ob_start();
        ?>
        <div class="swpdp-accordion">
            <?php foreach ($items as $i => $item) : ?>
                <details class="swpdp-accordion__item" <?php echo 0 === $i ? 'open' : ''; ?>>
                    <summary><?php echo esc_html($item[0]); ?><span class="swpdp-accordion__icon" aria-hidden="true"></span></summary>
                    <div class="swpdp-accordion__body swpdp-prose"><?php echo wp_kses_post(wpautop($item[1])); ?></div>
                </details>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_reviews($atts) {
        $product = self::product_from_atts($atts);
        if (!$product) {
            return '';
        }
        self::enqueue();
        $settings = function_exists('superwoo_get_settings') ? superwoo_get_settings() : [];
        $full = '';
        if (class_exists('SuperWoo_Product_Reviews') && !empty($settings['enable_reviews'])) {
            $full = (new SuperWoo_Product_Reviews())->render($product->get_id());
        }
        if ((int) $product->get_review_count() > 0) {
            return '<div id="reviews" class="swpdp-reviews">' . $full . '</div>';
        }
        $v = self::values($product->get_id());
        $name = '' !== $v['title'] ? $v['title'] : $product->get_name();
        ob_start();
        ?>
        <div id="reviews" class="swpdp-reviews">
            <div class="swpdp-reviews__empty">
                <div>
                    <h2 class="swpdp-h2 swpdp-h2--sm"><?php esc_html_e('Customer reviews', 'superwoo'); ?></h2>
                    <p><?php echo esc_html(sprintf(__('No reviews yet. Tried %s? Your experience helps others choose.', 'superwoo'), $name)); ?></p>
                </div>
                <?php if ($product->get_reviews_allowed() && '' !== $full) : ?>
                    <button type="button" class="swpdp-btn swpdp-btn--green" data-swpdp-toggle-reviews aria-expanded="false" aria-controls="swpdp-review-form"><?php esc_html_e('Write the first review', 'superwoo'); ?></button>
                <?php endif; ?>
            </div>
            <?php if ('' !== $full) : ?><div id="swpdp-review-form" class="swpdp-reviews__form" hidden><?php echo $full; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the reviews template. ?></div><?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_related($atts) {
        $product = self::product_from_atts($atts);
        if (!$product) {
            return '';
        }
        self::enqueue();
        $atts = shortcode_atts(['limit' => 4, 'heading' => __('You may also like', 'superwoo')], $atts);
        $ids = wc_get_related_products($product->get_id(), max(1, min(8, absint($atts['limit']))));
        if (empty($ids)) {
            return '';
        }
        ob_start();
        ?>
        <section class="swpdp-related" aria-labelledby="swpdp-related-title">
            <?php if ('' !== $atts['heading']) : ?><h2 id="swpdp-related-title" class="swpdp-h2"><?php echo esc_html($atts['heading']); ?></h2><?php endif; ?>
            <ul class="swpdp-related__grid">
                <?php foreach ($ids as $id) : ?>
                    <?php
                    $item = wc_get_product($id);
                    if (!$item instanceof WC_Product || !$item->is_visible()) {
                        continue;
                    }
                    if ($item->is_type('variable')) {
                        $price = (float) $item->get_variation_price('min', true);
                        $regular = (float) $item->get_variation_regular_price('min', true);
                    } else {
                        $price = (float) wc_get_price_to_display($item);
                        $regular = (float) wc_get_price_to_display($item, ['price' => $item->get_regular_price()]);
                    }
                    $off = self::save_percent($price, $regular);
                    ?>
                    <li>
                        <a class="swpdp-card" href="<?php echo esc_url($item->get_permalink()); ?>">
                            <span class="swpdp-card__media"><?php echo wp_kses_post($item->get_image('woocommerce_thumbnail', ['class' => 'swpdp-card__img', 'alt' => ''])); ?><?php if ($off) : ?><span class="swpdp-card__off"><?php echo esc_html('−' . $off . '%'); ?></span><?php endif; ?></span>
                            <span class="swpdp-card__name"><?php echo esc_html($item->get_name()); ?></span>
                            <span class="swpdp-card__price"><b><?php echo wp_kses_post(wc_price($price)); ?></b><?php if ($off) : ?> <s><?php echo wp_kses_post(wc_price($regular)); ?></s><?php endif; ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php
        return ob_get_clean();
    }

    /** Long description, only for products without benefits/ingredients filled in. */
    public function shortcode_description($atts) {
        $product = self::product_from_atts($atts);
        if (!$product) {
            return '';
        }
        self::enqueue();
        $v = self::values($product->get_id());
        if (self::benefit_rows($v['benefits']) || self::ingredient_rows($v['ingredients'])) {
            return '';
        }
        $html = (string) $product->get_description();
        if ('' === trim(wp_strip_all_tags($html))) {
            return '';
        }
        return '<section class="swpdp-description"><h2 class="swpdp-h2">' . esc_html__('About this product', 'superwoo') . '</h2><div class="swpdp-prose">' . wp_kses_post(wpautop(do_shortcode($html))) . '</div></section>';
    }

    /** Mobile buy bar: pack name, price, Add to cart, Buy now (proxies the real form). */
    public function shortcode_sticky($atts) {
        $product = self::product_from_atts($atts);
        if (!$product || !$product->is_purchasable()) {
            return '';
        }
        self::enqueue();
        $v = self::values($product->get_id());
        $p = self::initial_price($product);
        ob_start();
        ?>
        <div class="swpdp-sticky" data-swpdp-sticky hidden>
            <div class="swpdp-sticky__price">
                <span class="swpdp-sticky__label" data-swpdp-sticky-label><?php echo esc_html('' !== $v['title'] ? $v['title'] : $product->get_name()); ?></span>
                <span class="swpdp-sticky__amount" data-swpdp-sticky-amount><?php echo wp_kses_post(wc_price($p['price'])); ?></span>
            </div>
            <button type="button" class="swpdp-btn swpdp-btn--outline" data-swpdp-sticky-add><?php esc_html_e('Add to cart', 'superwoo'); ?></button>
            <button type="button" class="swpdp-btn swpdp-btn--green" data-swpdp-sticky-buy hidden><?php esc_html_e('Buy now', 'superwoo'); ?></button>
        </div>
        <?php
        return ob_get_clean();
    }

    /* ---------------------------------------------------------------- */
    /* Admin                                                             */
    /* ---------------------------------------------------------------- */

    public function admin_menu() {
        add_submenu_page('superwoo-settings', __('Product content', 'superwoo'), __('Product content', 'superwoo'), 'manage_woocommerce', 'superwoo-product-content', [$this, 'render_settings_page']);
    }

    public function render_settings_page() {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $s = self::settings();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Product content', 'superwoo'); ?></h1>
            <?php if (isset($_GET['updated'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?><div class="notice notice-success"><p><?php esc_html_e('Saved.', 'superwoo'); ?></p></div><?php endif; ?>
            <p><?php esc_html_e('Site-wide text for the [superwoo_pdp_accordion] block. Each product\'s own content is in its "Product page content (SuperWoo)" box.', 'superwoo'); ?></p>
            <p><code>[superwoo_pdp_heading] [superwoo_pdp_price] [superwoo_pdp_tags] [superwoo_pdp_benefits] [superwoo_pdp_ingredients] [superwoo_pdp_howto] [superwoo_pdp_accordion] [superwoo_pdp_description] [superwoo_pdp_reviews] [superwoo_pdp_related] [superwoo_pdp_sticky]</code></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="superwoo_save_product_content">
                <?php wp_nonce_field('superwoo_save_product_content'); ?>
                <table class="form-table" role="presentation">
                    <tr><th scope="row"><label for="swpdp-ship-title"><?php esc_html_e('Shipping heading', 'superwoo'); ?></label></th>
                        <td><input id="swpdp-ship-title" type="text" name="shipping_title" class="regular-text" value="<?php echo esc_attr($s['shipping_title']); ?>"></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Shipping & returns text', 'superwoo'); ?></th>
                        <td><?php wp_editor($s['shipping_text'], 'swpdp_shipping_text', ['textarea_name' => 'shipping_text', 'textarea_rows' => 6, 'media_buttons' => false, 'teeny' => true]); ?>
                        <p class="description"><?php esc_html_e('Shown in every product\'s dropdowns. Empty: hidden.', 'superwoo'); ?></p></td></tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public function save_settings() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to do this.', 'superwoo'), 403);
        }
        check_admin_referer('superwoo_save_product_content');
        update_option(self::OPTION, [
            'shipping_title' => isset($_POST['shipping_title']) ? sanitize_text_field(wp_unslash($_POST['shipping_title'])) : '',
            'shipping_text' => isset($_POST['shipping_text']) ? wp_kses_post(wp_unslash($_POST['shipping_text'])) : '',
        ], false);
        wp_safe_redirect(add_query_arg(['page' => 'superwoo-product-content', 'updated' => 1], admin_url('admin.php')));
        exit;
    }

    public function add_meta_box() {
        add_meta_box('superwoo_pdp_box', __('Product page content (SuperWoo)', 'superwoo'), [$this, 'render_meta_box'], 'product', 'normal', 'default');
    }

    public function render_meta_box($post) {
        wp_nonce_field('superwoo_save_pdp_fields', 'superwoo_pdp_nonce');
        $values = self::values($post->ID);
        echo '<p class="description">' . esc_html__('Shown by the SuperWoo blocks in the product template. Empty fields hide their section.', 'superwoo') . '</p><table class="form-table" role="presentation">';
        foreach (self::fields() as $key => $field) {
            list($label, $type, $help) = $field;
            $id = 'superwoo_pdp_' . $key;
            $name = 'superwoo_pdp[' . $key . ']';
            echo '<tr><th scope="row"><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label></th><td>';
            if ('text' === $type) {
                echo '<input type="text" class="large-text" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" value="' . esc_attr($values[$key]) . '">';
            } else {
                echo '<textarea class="large-text' . ('lines' === $type ? ' code' : '') . '" rows="' . ('lines' === $type ? 5 : 3) . '" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '">' . esc_textarea($values[$key]) . '</textarea>';
            }
            if ('' !== $help) {
                echo '<p class="description">' . esc_html($help) . '</p>';
            }
            echo '</td></tr>';
        }
        echo '</table>';
    }

    public function save_product_fields($post_id) {
        if (empty($_POST['superwoo_pdp_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['superwoo_pdp_nonce'])), 'superwoo_save_pdp_fields')) {
            return;
        }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id) || !current_user_can('edit_product', $post_id)) {
            return;
        }
        $input = isset($_POST['superwoo_pdp']) && is_array($_POST['superwoo_pdp']) ? wp_unslash($_POST['superwoo_pdp']) : [];
        $clean = [];
        foreach (self::fields() as $key => $field) {
            $value = isset($input[$key]) && is_scalar($input[$key]) ? (string) $input[$key] : '';
            if ('text' === $field[1]) {
                $clean[$key] = sanitize_text_field($value);
            } elseif ('html' === $field[1]) {
                $clean[$key] = wp_kses_post($value);
            } else {
                $clean[$key] = sanitize_textarea_field($value);
            }
        }
        if ('' === implode('', $clean)) {
            delete_post_meta($post_id, self::META);
            return;
        }
        update_post_meta($post_id, self::META, $clean);
    }

    public function variation_fields($loop, $variation_data, $variation) {
        $id = $variation->ID;
        $loop = (int) $loop;
        ?>
        <div class="superwoo-pack-fields" style="clear:both;padding-top:6px">
            <p class="form-row form-row-first">
                <label for="superwoo_pack_units_<?php echo $loop; ?>"><?php esc_html_e('Units in this pack (per-unit price)', 'superwoo'); ?></label>
                <input type="number" min="0" step="1" id="superwoo_pack_units_<?php echo $loop; ?>" name="superwoo_pack_units[<?php echo $loop; ?>]" value="<?php echo esc_attr(get_post_meta($id, '_superwoo_pack_units', true)); ?>" placeholder="1">
            </p>
            <p class="form-row form-row-last">
                <label for="superwoo_pack_tag_<?php echo $loop; ?>"><?php esc_html_e('Pack tag', 'superwoo'); ?></label>
                <input type="text" id="superwoo_pack_tag_<?php echo $loop; ?>" name="superwoo_pack_tag[<?php echo $loop; ?>]" value="<?php echo esc_attr(get_post_meta($id, '_superwoo_pack_tag', true)); ?>" placeholder="<?php esc_attr_e('e.g. Best value', 'superwoo'); ?>">
            </p>
            <p class="form-row form-row-full">
                <label for="superwoo_pack_label_<?php echo $loop; ?>"><?php esc_html_e('Pack line', 'superwoo'); ?></label>
                <input type="text" id="superwoo_pack_label_<?php echo $loop; ?>" name="superwoo_pack_label[<?php echo $loop; ?>]" value="<?php echo esc_attr(get_post_meta($id, '_superwoo_pack_label', true)); ?>" placeholder="<?php esc_attr_e('e.g. 1 bottle · 1 month', 'superwoo'); ?>">
            </p>
        </div>
        <?php
    }

    public function save_variation_fields($variation_id, $loop) {
        if (!current_user_can('edit_product', $variation_id)) {
            return;
        }
        // WooCommerce checks its own nonce before this action runs.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $units = isset($_POST['superwoo_pack_units'][$loop]) ? absint(wp_unslash($_POST['superwoo_pack_units'][$loop])) : 0;
        $tag = isset($_POST['superwoo_pack_tag'][$loop]) ? sanitize_text_field(wp_unslash($_POST['superwoo_pack_tag'][$loop])) : '';
        $label = isset($_POST['superwoo_pack_label'][$loop]) ? sanitize_text_field(wp_unslash($_POST['superwoo_pack_label'][$loop])) : '';
        // phpcs:enable
        foreach (['_superwoo_pack_units' => $units ? (string) $units : '', '_superwoo_pack_tag' => $tag, '_superwoo_pack_label' => $label] as $key => $value) {
            if ('' === $value) {
                delete_post_meta($variation_id, $key);
            } else {
                update_post_meta($variation_id, $key, $value);
            }
        }
    }
}
