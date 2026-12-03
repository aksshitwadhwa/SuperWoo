<?php
defined('ABSPATH') || exit;

/** Reusable, WooCommerce-compatible filters for shop and product archive pages. */
class SuperWoo_Shop_Filters {
    const CATEGORY_PARAM = 'superwoo_product_cat';
    const STOCK_PARAM = 'superwoo_stock_status';
    const SALE_PARAM = 'superwoo_on_sale';
    const RATING_PARAM = 'superwoo_rating';

    public function hooks() {
        add_shortcode('superwoo_shop_filters', [$this, 'shortcode']);
        add_action('pre_get_posts', [$this, 'apply_archive_filters']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
        add_action('elementor/widgets/register', [$this, 'register_elementor_widget']);
    }

    public function shortcode($atts) {
        $visibility = self::visibility_defaults();
        $atts = shortcode_atts([
            'title' => __('Filter products', 'superwoo'),
            'show_title' => 'yes',
            'show_search' => $visibility['show_search'] ? 'yes' : 'no',
            'show_categories' => $visibility['show_categories'] ? 'yes' : 'no',
            'show_price' => $visibility['show_price'] ? 'yes' : 'no',
            'show_attributes' => $visibility['show_attributes'] ? 'yes' : 'no',
            'show_stock' => $visibility['show_stock'] ? 'yes' : 'no',
            'show_sale' => $visibility['show_sale'] ? 'yes' : 'no',
            'show_rating' => $visibility['show_rating'] ? 'yes' : 'no',
            'show_sort' => $visibility['show_sort'] ? 'yes' : 'no',
        ], $atts, 'superwoo_shop_filters');

        return self::render([
            'title' => (string) $atts['title'],
            'show_title' => 'yes' === $atts['show_title'],
            'show_search' => 'yes' === $atts['show_search'],
            'show_categories' => 'yes' === $atts['show_categories'],
            'show_price' => 'yes' === $atts['show_price'],
            'show_attributes' => 'yes' === $atts['show_attributes'],
            'show_stock' => 'yes' === $atts['show_stock'],
            'show_sale' => 'yes' === $atts['show_sale'],
            'show_rating' => 'yes' === $atts['show_rating'],
            'show_sort' => 'yes' === $atts['show_sort'],
        ]);
    }

    public function register_assets() {
        wp_register_style('superwoo-shop-filters', SUPERWOO_URL . 'public/css/shop-filters.css', [], SUPERWOO_VERSION);
        wp_register_script('superwoo-shop-filters', SUPERWOO_URL . 'public/js/shop-filters.js', [], SUPERWOO_VERSION, true);
    }

    public function register_elementor_widget($widgets_manager) {
        if (!class_exists('Elementor\\Widget_Base')) {
            return;
        }

        require_once SUPERWOO_PATH . 'includes/class-elementor-shop-filters-widget.php';
        $widgets_manager->register(new SuperWoo_Elementor_Shop_Filters_Widget());
    }

    public static function render($args = []) {
        if (!function_exists('wc_get_page_permalink')) {
            return '';
        }

        $visibility = self::visibility_defaults();
        $args = wp_parse_args($args, [
            'title' => __('Filter products', 'superwoo'),
            'show_title' => true,
            'show_search' => $visibility['show_search'],
            'show_categories' => $visibility['show_categories'],
            'show_price' => $visibility['show_price'],
            'show_attributes' => $visibility['show_attributes'],
            'show_stock' => $visibility['show_stock'],
            'show_sale' => $visibility['show_sale'],
            'show_rating' => $visibility['show_rating'],
            'show_sort' => $visibility['show_sort'],
        ]);

        // SuperWoo settings are the global visibility source of truth. This
        // also keeps existing Elementor widgets in sync after an admin
        // disables a filter, even when that widget has older saved controls.
        foreach ($visibility as $key => $enabled) {
            if (!$enabled) {
                $args[$key] = false;
            }
        }
        wp_enqueue_style('superwoo-shop-filters');
        wp_enqueue_script('superwoo-shop-filters');

        $attributes = self::attributes();
        $categories = get_terms([
            'taxonomy' => 'product_cat',
            'hide_empty' => true,
            'orderby' => 'name',
            'order' => 'ASC',
        ]);
        $selected_categories = self::selected_categories();
        $filter_id = wp_unique_id('superwoo-shop-filters-');
        $price_bounds = self::price_bounds();
        $price_min = self::request_number('min_price');
        $price_max = self::request_number('max_price');
        $price_min = '' !== $price_min ? (float) $price_min : $price_bounds['min'];
        $price_max = '' !== $price_max ? (float) $price_max : $price_bounds['max'];
        $price_min = min(max($price_min, $price_bounds['min']), $price_bounds['max']);
        $price_max = max(min($price_max, $price_bounds['max']), $price_min);

        $active_chips = self::active_chips($categories, $attributes, $price_bounds);
        $visible_limit = 6;

        ob_start();
        ?>
        <?php // Start collapsed on mobile so the panel never shows full-size while
              // a page optimizer (e.g. WP Rocket's delayed JS) holds back shop-filters.js. ?>
        <div class="superwoo-shop-filters-shell is-mobile-ready" data-superwoo-filter-shell>
        <button class="superwoo-shop-filters__mobile-toggle" type="button" aria-label="<?php esc_attr_e('Filter products', 'superwoo'); ?>" aria-expanded="false" aria-controls="<?php echo esc_attr($filter_id); ?>" data-superwoo-filter-toggle>
            <svg class="superwoo-shop-filters__mobile-toggle-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M7 12h10m-7 6h4" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2"></path><circle cx="8" cy="6" r="2" fill="currentColor"></circle><circle cx="15" cy="12" r="2" fill="currentColor"></circle><circle cx="12" cy="18" r="2" fill="currentColor"></circle></svg>
            <span><?php esc_html_e('Filter', 'superwoo'); ?></span>
            <?php if ($active_chips) : ?><span class="superwoo-shop-filters__mobile-count"><?php echo esc_html(count($active_chips)); ?></span><?php endif; ?>
        </button>
        <form id="<?php echo esc_attr($filter_id); ?>" class="superwoo-shop-filters" method="get" action="" data-superwoo-auto-apply>
            <div class="superwoo-shop-filters__head">
                <?php if (!empty($args['show_title']) && '' !== trim((string) $args['title'])) : ?>
                    <h4 class="superwoo-shop-filters__title"><?php echo esc_html($args['title']); ?></h4>
                <?php endif; ?>
                <?php if ($active_chips) : ?>
                    <a class="superwoo-shop-filters__clear-all" href="<?php echo esc_url(self::clear_url()); ?>"><?php esc_html_e('Clear all', 'superwoo'); ?></a>
                <?php endif; ?>
                <button class="superwoo-shop-filters__close" type="button" aria-label="<?php esc_attr_e('Close filters', 'superwoo'); ?>" data-superwoo-filter-close>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2"></path></svg>
                </button>
            </div>

            <?php if ($active_chips) : ?>
                <div class="superwoo-shop-filters__active" aria-label="<?php esc_attr_e('Active filters', 'superwoo'); ?>">
                    <?php foreach ($active_chips as $chip) : ?>
                        <a class="superwoo-shop-filters__chip" href="<?php echo esc_url($chip['url']); ?>" aria-label="<?php echo esc_attr(sprintf(__('Remove filter: %s', 'superwoo'), $chip['label'])); ?>">
                            <span><?php echo esc_html($chip['label']); ?></span>
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 7l10 10M17 7 7 17" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2.2"></path></svg>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($args['show_search'])) : ?>
                <div class="superwoo-shop-filters__field superwoo-shop-filters__field--search">
                    <label for="superwoo-filter-search" class="screen-reader-text"><?php esc_html_e('Search products', 'superwoo'); ?></label>
                    <input id="superwoo-filter-search" type="search" name="s" value="<?php echo esc_attr(self::request_string('s')); ?>" placeholder="<?php esc_attr_e('Search products…', 'superwoo'); ?>">
                    <input type="hidden" name="post_type" value="product">
                </div>
            <?php endif; ?>

            <?php if (!empty($args['show_categories']) && !empty($categories) && !is_wp_error($categories)) : ?>
                <?php $picked = count(array_intersect(wp_list_pluck($categories, 'slug'), $selected_categories)); ?>
                <details class="superwoo-shop-filters__section" open>
                    <summary><?php esc_html_e('Categories', 'superwoo'); ?><?php if ($picked) : ?><span class="superwoo-shop-filters__badge"><?php echo esc_html($picked); ?></span><?php endif; ?></summary>
                    <fieldset class="superwoo-shop-filters__field">
                        <legend class="screen-reader-text"><?php esc_html_e('Categories', 'superwoo'); ?></legend>
                        <div class="superwoo-shop-filters__choices superwoo-shop-filters__choices--list<?php echo count($categories) > $visible_limit ? ' is-collapsible is-collapsed' : ''; ?>" data-superwoo-filter-list>
                            <?php foreach ($categories as $category) : ?>
                                <label><input type="checkbox" name="<?php echo esc_attr(self::CATEGORY_PARAM); ?>[]" value="<?php echo esc_attr($category->slug); ?>" <?php checked(in_array($category->slug, $selected_categories, true)); ?>> <span class="superwoo-shop-filters__name"><?php echo esc_html($category->name); ?></span> <span class="superwoo-shop-filters__count"><?php echo esc_html((int) $category->count); ?></span></label>
                            <?php endforeach; ?>
                        </div>
                        <?php if (count($categories) > $visible_limit) : ?>
                            <button type="button" class="superwoo-shop-filters__more" data-superwoo-filter-more data-more="<?php echo esc_attr(sprintf(__('Show all (%d)', 'superwoo'), count($categories))); ?>" data-less="<?php esc_attr_e('Show less', 'superwoo'); ?>" aria-expanded="false"><?php echo esc_html(sprintf(__('Show all (%d)', 'superwoo'), count($categories))); ?></button>
                        <?php endif; ?>
                    </fieldset>
                </details>
            <?php endif; ?>

            <?php if (!empty($args['show_price'])) : ?>
                <details class="superwoo-shop-filters__section" open>
                    <summary><?php esc_html_e('Price', 'superwoo'); ?></summary>
                    <fieldset class="superwoo-shop-filters__field">
                        <legend class="screen-reader-text"><?php esc_html_e('Price', 'superwoo'); ?></legend>
                        <div class="superwoo-shop-filters__price-slider" data-superwoo-price-slider data-min="<?php echo esc_attr($price_bounds['min']); ?>" data-max="<?php echo esc_attr($price_bounds['max']); ?>" data-currency="<?php echo esc_attr(get_woocommerce_currency()); ?>">
                            <div class="superwoo-shop-filters__price-track" aria-hidden="true"><span></span></div>
                            <input class="superwoo-shop-filters__price-range superwoo-shop-filters__price-range--min" type="range" name="min_price" min="<?php echo esc_attr($price_bounds['min']); ?>" max="<?php echo esc_attr($price_bounds['max']); ?>" step="<?php echo esc_attr($price_bounds['step']); ?>" value="<?php echo esc_attr($price_min); ?>" aria-label="<?php esc_attr_e('Minimum price', 'superwoo'); ?>">
                            <input class="superwoo-shop-filters__price-range superwoo-shop-filters__price-range--max" type="range" name="max_price" min="<?php echo esc_attr($price_bounds['min']); ?>" max="<?php echo esc_attr($price_bounds['max']); ?>" step="<?php echo esc_attr($price_bounds['step']); ?>" value="<?php echo esc_attr($price_max); ?>" aria-label="<?php esc_attr_e('Maximum price', 'superwoo'); ?>">
                        </div>
                        <div class="superwoo-shop-filters__price-values" aria-live="polite">
                            <span data-superwoo-price-min><?php echo wp_kses_post(wc_price($price_min)); ?></span>
                            <span class="superwoo-shop-filters__price-sep" aria-hidden="true">–</span>
                            <span data-superwoo-price-max><?php echo wp_kses_post(wc_price($price_max)); ?></span>
                        </div>
                    </fieldset>
                </details>
            <?php endif; ?>

            <?php if (!empty($args['show_attributes'])) : foreach ($attributes as $attribute) : ?>
                <?php $terms = get_terms(['taxonomy' => $attribute['taxonomy'], 'hide_empty' => true, 'orderby' => 'name', 'order' => 'ASC']); ?>
                <?php if (empty($terms) || is_wp_error($terms)) { continue; } ?>
                <?php $param = 'superwoo_filter_' . $attribute['taxonomy']; $selected = self::request_array($param); ?>
                <details class="superwoo-shop-filters__section" <?php echo $selected ? 'open' : ''; ?>>
                    <summary><?php echo esc_html($attribute['label']); ?><?php if ($selected) : ?><span class="superwoo-shop-filters__badge"><?php echo esc_html(count($selected)); ?></span><?php endif; ?></summary>
                    <fieldset class="superwoo-shop-filters__field">
                        <legend class="screen-reader-text"><?php echo esc_html($attribute['label']); ?></legend>
                        <div class="superwoo-shop-filters__choices superwoo-shop-filters__choices--chips">
                            <?php foreach ($terms as $term) : ?>
                                <label><input type="checkbox" name="<?php echo esc_attr($param); ?>[]" value="<?php echo esc_attr($term->slug); ?>" <?php checked(in_array($term->slug, $selected, true)); ?>> <span class="superwoo-shop-filters__name"><?php echo esc_html($term->name); ?></span></label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                </details>
            <?php endforeach; endif; ?>

            <?php if (!empty($args['show_stock'])) : ?>
                <?php $stock = self::request_string(self::STOCK_PARAM); ?>
                <details class="superwoo-shop-filters__section" open>
                    <summary><?php esc_html_e('Availability', 'superwoo'); ?></summary>
                    <fieldset class="superwoo-shop-filters__field">
                        <legend class="screen-reader-text"><?php esc_html_e('Availability', 'superwoo'); ?></legend>
                        <div class="superwoo-shop-filters__choices superwoo-shop-filters__choices--chips">
                            <?php foreach (['' => __('Any', 'superwoo'), 'instock' => __('In stock', 'superwoo'), 'outofstock' => __('Out of stock', 'superwoo'), 'onbackorder' => __('On backorder', 'superwoo')] as $value => $label) : ?>
                                <label><input type="radio" name="<?php echo esc_attr(self::STOCK_PARAM); ?>" value="<?php echo esc_attr($value); ?>" <?php checked($value, $stock); ?>> <span class="superwoo-shop-filters__name"><?php echo esc_html($label); ?></span></label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                </details>
            <?php endif; ?>

            <?php if (!empty($args['show_rating'])) : ?>
                <details class="superwoo-shop-filters__section" open>
                    <summary><?php esc_html_e('Customer rating', 'superwoo'); ?></summary>
                    <fieldset class="superwoo-shop-filters__field">
                        <legend class="screen-reader-text"><?php esc_html_e('Customer rating', 'superwoo'); ?></legend>
                        <div class="superwoo-shop-filters__ratings">
                            <label class="superwoo-shop-filters__rating">
                                <input type="radio" name="<?php echo esc_attr(self::RATING_PARAM); ?>" value="" <?php checked('', self::request_string(self::RATING_PARAM)); ?>>
                                <span class="superwoo-shop-filters__rating-label"><?php esc_html_e('Any rating', 'superwoo'); ?></span>
                            </label>
                            <?php foreach ([5, 4, 3, 2, 1] as $value) : ?>
                                <label class="superwoo-shop-filters__rating">
                                    <input type="radio" name="<?php echo esc_attr(self::RATING_PARAM); ?>" value="<?php echo esc_attr($value); ?>" <?php checked((string) $value, self::request_string(self::RATING_PARAM)); ?>>
                                    <span class="superwoo-shop-filters__stars" aria-hidden="true"><?php echo esc_html(str_repeat('★', $value) . str_repeat('☆', 5 - $value)); ?></span>
                                    <span class="superwoo-shop-filters__rating-label"><?php echo esc_html(sprintf(_n('%d star & up', '%d stars & up', $value, 'superwoo'), $value)); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                </details>
            <?php endif; ?>

            <?php if (!empty($args['show_sale'])) : ?><label class="superwoo-shop-filters__toggle"><input type="checkbox" name="<?php echo esc_attr(self::SALE_PARAM); ?>" value="1" <?php checked('1', self::request_string(self::SALE_PARAM)); ?>> <span><?php esc_html_e('On sale only', 'superwoo'); ?></span></label><?php endif; ?>

            <?php if (!empty($args['show_sort'])) : ?><div class="superwoo-shop-filters__field superwoo-shop-filters__field--sort">
                <label for="superwoo-filter-sort"><?php esc_html_e('Sort by', 'superwoo'); ?></label>
                <select id="superwoo-filter-sort" name="orderby">
                    <?php foreach (self::sorting_options() as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($value, self::request_string('orderby')); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div><?php endif; ?>

            <div class="superwoo-shop-filters__actions">
                <button type="submit"><?php esc_html_e('Apply filters', 'superwoo'); ?></button>
                <button type="button" class="superwoo-shop-filters__done" data-superwoo-filter-close><?php esc_html_e('Show results', 'superwoo'); ?></button>
                <?php if ($active_chips) : ?><a href="<?php echo esc_url(self::clear_url()); ?>"><?php esc_html_e('Clear filters', 'superwoo'); ?></a><?php endif; ?>
            </div>
        </form>
        </div>
        <?php
        return ob_get_clean();
    }

    /** Default filter visibility configured from WooCommerce > SuperWoo. */
    public static function visibility_defaults() {
        $settings = superwoo_get_settings();
        $visibility = [];
        foreach (['search', 'categories', 'price', 'attributes', 'stock', 'sale', 'rating', 'sort'] as $filter) {
            $visibility['show_' . $filter] = !empty($settings['shop_filter_show_' . $filter]);
        }
        return $visibility;
    }

    public function apply_archive_filters($query) {
        if (is_admin() || !$query->is_main_query() || (!is_shop() && !is_product_taxonomy())) {
            return;
        }

        $tax_query = (array) $query->get('tax_query');
        $categories = self::request_array(self::CATEGORY_PARAM);
        if ($categories) {
            $tax_query[] = ['taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => $categories, 'operator' => 'IN'];
        }
        foreach (self::attributes() as $attribute) {
            $terms = self::request_array('superwoo_filter_' . $attribute['taxonomy']);
            if ($terms) {
                $tax_query[] = ['taxonomy' => $attribute['taxonomy'], 'field' => 'slug', 'terms' => $terms, 'operator' => 'IN'];
            }
        }
        if ($tax_query) {
            $query->set('tax_query', $tax_query);
        }

        $meta_query = (array) $query->get('meta_query');
        $stock_status = self::request_string(self::STOCK_PARAM);
        if (in_array($stock_status, ['instock', 'outofstock', 'onbackorder'], true)) {
            $meta_query[] = ['key' => '_stock_status', 'value' => $stock_status];
        }
        $rating = absint(self::request_string(self::RATING_PARAM));
        if ($rating >= 1 && $rating <= 5) {
            $meta_query[] = ['key' => '_wc_average_rating', 'value' => $rating, 'compare' => '>=', 'type' => 'DECIMAL'];
        }
        if ($meta_query) {
            $query->set('meta_query', $meta_query);
        }

        if ('1' === self::request_string(self::SALE_PARAM) && function_exists('wc_get_product_ids_on_sale')) {
            $sale_ids = array_map('absint', wc_get_product_ids_on_sale());
            $query->set('post__in', $sale_ids ?: [0]);
        }
    }

    public static function attributes() {
        $attributes = [];
        foreach ((array) wc_get_attribute_taxonomies() as $attribute) {
            $taxonomy = wc_attribute_taxonomy_name($attribute->attribute_name);
            if (taxonomy_exists($taxonomy)) {
                $attributes[] = ['taxonomy' => $taxonomy, 'label' => $attribute->attribute_label ?: wc_attribute_label($taxonomy)];
            }
        }
        return $attributes;
    }

    /** Return a safe slider range from WooCommerce's indexed product prices. */
    private static function price_bounds() {
        global $wpdb;

        $minimum = 0.0;
        $maximum = 1000.0;
        if (!empty($wpdb->wc_product_meta_lookup)) {
            $lookup = $wpdb->wc_product_meta_lookup;
            $row = $wpdb->get_row("SELECT MIN(lookup.min_price) AS minimum, MAX(lookup.max_price) AS maximum FROM {$lookup} AS lookup INNER JOIN {$wpdb->posts} AS products ON products.ID = lookup.product_id WHERE products.post_type = 'product' AND products.post_status = 'publish'"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            if ($row && null !== $row->maximum) {
                $minimum = max(0, (float) $row->minimum);
                $maximum = max($minimum + 1, (float) $row->maximum);
            }
        }

        $decimals = function_exists('wc_get_price_decimals') ? max(0, (int) wc_get_price_decimals()) : 2;
        $step = $decimals > 0 ? (string) (1 / (10 ** $decimals)) : '1';
        return ['min' => $minimum, 'max' => $maximum, 'step' => $step];
    }

    private static function sorting_options() {
        return [
            'menu_order' => __('Default sorting', 'superwoo'),
            'popularity' => __('Sort by popularity', 'superwoo'),
            'rating' => __('Sort by average rating', 'superwoo'),
            'date' => __('Sort by latest', 'superwoo'),
            'price' => __('Sort by price: low to high', 'superwoo'),
            'price-desc' => __('Sort by price: high to low', 'superwoo'),
        ];
    }

    private static function request_string($key) {
        return isset($_GET[$key]) && !is_array($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
    }

    private static function request_number($key) {
        $value = self::request_string($key);
        return is_numeric($value) && (float) $value >= 0 ? (string) $value : '';
    }

    private static function request_array($key) {
        $values = isset($_GET[$key]) ? (array) wp_unslash($_GET[$key]) : [];
        // Nested arrays (?key[0][]=x) would reach sanitize_title() and throw a
        // PHP 8 TypeError in pre_get_posts, returning a 500 for the shop page.
        $values = array_map('strval', array_filter($values, 'is_scalar'));
        return array_values(array_unique(array_filter(array_map('sanitize_title', $values))));
    }

    /** Include the current product-category archive in the visible selection. */
    private static function selected_categories() {
        $categories = self::request_array(self::CATEGORY_PARAM);

        if (is_product_category()) {
            $term = get_queried_object();
            if ($term instanceof WP_Term && 'product_cat' === $term->taxonomy) {
                $categories[] = $term->slug;
            }
        }

        return array_values(array_unique(array_filter($categories)));
    }

    /**
     * Active filters as removable chips: [['label' => ..., 'url' => ...], ...].
     * Each URL is the current filter query without that one value (and without
     * pagination, so removing a filter never lands on an empty page 5).
     */
    private static function active_chips($categories, $attributes, $price_bounds) {
        $query = self::current_filter_query();
        $chips = [];
        $remove = static function ($key, $value = null) use ($query) {
            $next = $query;
            if (null === $value) {
                unset($next[$key]);
            } else {
                $next[$key] = array_values(array_diff((array) ($next[$key] ?? []), [$value]));
                if (!$next[$key]) {
                    unset($next[$key]);
                }
            }
            return self::filter_url($next);
        };

        $names = [];
        if (is_array($categories)) {
            foreach ($categories as $category) {
                $names[$category->slug] = $category->name;
            }
        }
        foreach (self::request_array(self::CATEGORY_PARAM) as $slug) {
            $chips[] = ['label' => $names[$slug] ?? $slug, 'url' => $remove(self::CATEGORY_PARAM, $slug)];
        }

        $min = self::request_number('min_price');
        $max = self::request_number('max_price');
        $min_moved = '' !== $min && (float) $min > (float) $price_bounds['min'];
        $max_moved = '' !== $max && (float) $max < (float) $price_bounds['max'];
        if ($min_moved || $max_moved) {
            $from = $min_moved ? (float) $min : (float) $price_bounds['min'];
            $to = $max_moved ? (float) $max : (float) $price_bounds['max'];
            $without_price = $query;
            unset($without_price['min_price'], $without_price['max_price']);
            $chips[] = [
                'label' => wp_strip_all_tags(wc_price($from, ['decimals' => 0])) . ' – ' . wp_strip_all_tags(wc_price($to, ['decimals' => 0])),
                'url' => self::filter_url($without_price),
            ];
        }

        foreach ($attributes as $attribute) {
            $param = 'superwoo_filter_' . $attribute['taxonomy'];
            foreach (self::request_array($param) as $slug) {
                $term = get_term_by('slug', $slug, $attribute['taxonomy']);
                $chips[] = ['label' => $attribute['label'] . ': ' . ($term ? $term->name : $slug), 'url' => $remove($param, $slug)];
            }
        }

        $stock_labels = ['instock' => __('In stock', 'superwoo'), 'outofstock' => __('Out of stock', 'superwoo'), 'onbackorder' => __('On backorder', 'superwoo')];
        $stock = self::request_string(self::STOCK_PARAM);
        if (isset($stock_labels[$stock])) {
            $chips[] = ['label' => $stock_labels[$stock], 'url' => $remove(self::STOCK_PARAM)];
        }
        $rating = absint(self::request_string(self::RATING_PARAM));
        if ($rating >= 1 && $rating <= 5) {
            $chips[] = ['label' => sprintf(_n('%d star & up', '%d stars & up', $rating, 'superwoo'), $rating), 'url' => $remove(self::RATING_PARAM)];
        }
        if ('1' === self::request_string(self::SALE_PARAM)) {
            $chips[] = ['label' => __('On sale', 'superwoo'), 'url' => $remove(self::SALE_PARAM)];
        }
        if ('' !== self::request_string('s')) {
            $chips[] = ['label' => sprintf(__('“%s”', 'superwoo'), self::request_string('s')), 'url' => $remove('s')];
        }
        return $chips;
    }

    /** Build a filter URL; add_query_arg() does not encode values itself. */
    private static function filter_url($query) {
        if (!$query) {
            return self::clear_url();
        }
        $encoded = [];
        foreach ($query as $key => $value) {
            $encoded[$key] = is_array($value) ? array_map('rawurlencode', array_map('strval', $value)) : rawurlencode((string) $value);
        }
        return add_query_arg($encoded, self::clear_url());
    }

    /** The filter-related query args in the current request, sanitized. */
    private static function current_filter_query() {
        $query = [];
        foreach ([self::CATEGORY_PARAM] as $key) {
            if ($values = self::request_array($key)) {
                $query[$key] = $values;
            }
        }
        foreach (self::attributes() as $attribute) {
            $key = 'superwoo_filter_' . $attribute['taxonomy'];
            if ($values = self::request_array($key)) {
                $query[$key] = $values;
            }
        }
        foreach (['min_price', 'max_price'] as $key) {
            if ('' !== self::request_number($key)) {
                $query[$key] = self::request_number($key);
            }
        }
        foreach ([self::STOCK_PARAM, self::RATING_PARAM, self::SALE_PARAM, 'orderby', 's', 'post_type'] as $key) {
            if ('' !== self::request_string($key)) {
                $query[$key] = self::request_string($key);
            }
        }
        return $query;
    }

    private static function clear_url() {
        global $wp;
        $path = isset($wp->request) ? (string) $wp->request : '';
        // Filters change the result set, so never keep pagination.
        $path = preg_replace('#(^|/)page/\d+/?$#', '', $path);
        return trailingslashit(home_url('/' . ltrim($path, '/')));
    }
}
