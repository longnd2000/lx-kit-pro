<?php
/**
 * Theme-owned Variation Swatches for WooCommerce (no external plugin required).
 *
 * Renders Button / Color / Image swatches on Single Product pages using the
 * theme's existing `.variable-items-wrapper` / `.variable-item` styling, and
 * provides native WP Admin attribute type & term swatch meta support.
 *
 * @package LXLanding
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Helper: Escape HTML attribute or text safely in UTF-8.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function lx_woo_swatch_esc($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Helper: Sanitize a hex color string (#rgb, #rrggbb, #rrggbbaa).
 *
 * @param string $color Raw color value.
 * @return string Empty string if invalid.
 */
function lx_woo_swatch_sanitize_hex($color) {
    $color = trim((string) $color);
    if ($color === '') {
        return '';
    }
    if (preg_match('/^#([a-fA-F0-9]{3}|[a-fA-F0-9]{6}|[a-fA-F0-9]{8})$/', $color)) {
        return $color;
    }
    return '';
}

/**
 * Resolve swatch display type for a product attribute (`button`, `color`, `image`).
 *
 * @param string $attribute Attribute taxonomy or custom attribute name.
 * @return string
 */
function lx_woo_get_attribute_swatch_type($attribute) {
    if (!taxonomy_exists($attribute) || !function_exists('wc_attribute_taxonomy_id_by_name')) {
        return 'button';
    }

    $attr_id = wc_attribute_taxonomy_id_by_name($attribute);
    if ($attr_id <= 0 || !function_exists('wc_get_attribute')) {
        return 'button';
    }

    $attr_obj = wc_get_attribute($attr_id);
    if (!$attr_obj || empty($attr_obj->type)) {
        return 'button';
    }

    if ($attr_obj->type === 'color') {
        return 'color';
    }
    if ($attr_obj->type === 'image') {
        return 'image';
    }

    return 'button';
}

/**
 * Resolve saved color hex from term meta (compatible with legacy WVS data).
 *
 * @param int $term_id Term ID.
 * @return string
 */
function lx_woo_get_term_swatch_color($term_id) {
    $keys = ['product_attribute_color', 'swatch_color', 'color'];
    foreach ($keys as $meta_key) {
        $raw = get_term_meta($term_id, $meta_key, true);
        $hex = lx_woo_swatch_sanitize_hex($raw);
        if ($hex !== '') {
            return $hex;
        }
    }
    return '';
}

/**
 * Resolve saved attachment ID from term meta (compatible with legacy WVS data).
 *
 * @param int $term_id Term ID.
 * @return int
 */
function lx_woo_get_term_swatch_image_id($term_id) {
    $keys = ['product_attribute_image', 'swatch_image', 'thumbnail_id'];
    foreach ($keys as $meta_key) {
        $raw = (int) get_term_meta($term_id, $meta_key, true);
        if ($raw > 0) {
            return $raw;
        }
    }
    return 0;
}

/**
 * Add helper class `lx-swatch-raw-select` to the native `<select>` element.
 *
 * @param string $html Original `<select>` HTML.
 * @return string
 */
function lx_woo_mark_raw_variation_select($html) {
    if (strpos($html, 'lx-swatch-raw-select') !== false) {
        return $html;
    }

    if (preg_match('/<select\b([^>]*)\bclass=(["\'])(.*?)\2/i', $html)) {
        return preg_replace(
            '/<select\b([^>]*)\bclass=(["\'])(.*?)\2/i',
            '<select$1class=$2$3 lx-swatch-raw-select$2',
            $html,
            1
        );
    }

    return preg_replace('/<select\b/i', '<select class="lx-swatch-raw-select"', $html, 1);
}

/**
 * Build a single `<li>` swatch item.
 *
 * @param string $swatch_type  Swatch type (`button`, `color`, `image`).
 * @param string $option_value Option value submitted in `<select>`.
 * @param string $option_label Human-readable label.
 * @param bool   $is_selected  Whether this option is currently selected.
 * @param int    $term_id      Taxonomy term ID (0 for custom attributes).
 * @return string
 */
function lx_woo_build_swatch_item_html($swatch_type, $option_value, $option_label, $is_selected, $term_id = 0) {
    $val_esc   = lx_woo_swatch_esc($option_value);
    $label_esc = lx_woo_swatch_esc($option_label);
    $checked   = $is_selected ? 'true' : 'false';
    $sel_class = $is_selected ? ' selected' : '';

    if ($swatch_type === 'color' && $term_id > 0) {
        $hex = lx_woo_get_term_swatch_color($term_id);
        if ($hex !== '') {
            $hex_esc = lx_woo_swatch_esc($hex);
            return '<li class="variable-item color-variable-item variable-item-color' . $sel_class . '"'
                . ' data-value="' . $val_esc . '"'
                . ' data-title="' . $label_esc . '"'
                . ' data-wvstooltip="' . $label_esc . '"'
                . ' role="radio"'
                . ' tabindex="0"'
                . ' aria-checked="' . $checked . '"'
                . ' aria-label="' . $label_esc . '">'
                . '<div class="variable-item-contents" style="background-color: ' . $hex_esc . ';">'
                . '<span class="variable-item-span variable-item-span-color" style="background-color: ' . $hex_esc . ';"></span>'
                . '</div>'
                . '</li>';
        }
    }

    if ($swatch_type === 'image' && $term_id > 0) {
        $img_id  = lx_woo_get_term_swatch_image_id($term_id);
        $img_url = $img_id > 0 ? wp_get_attachment_image_url($img_id, 'thumbnail') : '';
        if (!empty($img_url)) {
            $url_esc = lx_woo_swatch_esc($img_url);
            return '<li class="variable-item image-variable-item variable-item-image' . $sel_class . '"'
                . ' data-value="' . $val_esc . '"'
                . ' data-title="' . $label_esc . '"'
                . ' data-wvstooltip="' . $label_esc . '"'
                . ' role="radio"'
                . ' tabindex="0"'
                . ' aria-checked="' . $checked . '"'
                . ' aria-label="' . $label_esc . '">'
                . '<div class="variable-item-contents">'
                . '<img src="' . $url_esc . '" alt="' . $label_esc . '" loading="lazy" />'
                . '</div>'
                . '</li>';
        }
    }

    return '<li class="variable-item button-variable-item variable-item-button' . $sel_class . '"'
        . ' data-value="' . $val_esc . '"'
        . ' data-title="' . $label_esc . '"'
        . ' role="radio"'
        . ' tabindex="0"'
        . ' aria-checked="' . $checked . '"'
        . ' aria-label="' . $label_esc . '">'
        . '<div class="variable-item-contents">'
        . '<span class="variable-item-span variable-item-span-button">' . $label_esc . '</span>'
        . '</div>'
        . '</li>';
}

/**
 * Filter WooCommerce variation attribute dropdown HTML to prepend theme swatches.
 *
 * @param string $html Default `<select>` HTML.
 * @param array  $args Dropdown arguments.
 * @return string
 */
function lx_woo_render_variation_swatches_html($html, $args) {
    if (empty($html) || strpos($html, 'variable-items-wrapper') !== false) {
        return $html;
    }

    $options   = isset($args['options']) ? $args['options'] : [];
    $product   = isset($args['product']) ? $args['product'] : null;
    $attribute = isset($args['attribute']) ? (string) $args['attribute'] : '';

    if (empty($options) || !is_array($options) || !($product instanceof WC_Product) || $attribute === '') {
        return $html;
    }

    $selected_raw = isset($args['selected']) ? (string) $args['selected'] : '';
    $swatch_type  = lx_woo_get_attribute_swatch_type($attribute);
    $items_html   = '';

    if (taxonomy_exists($attribute)) {
        $terms = wc_get_product_terms($product->get_id(), $attribute, ['fields' => 'all']);
        if (!is_array($terms) || empty($terms)) {
            return $html;
        }
        $selected_slug = sanitize_title($selected_raw);

        foreach ($terms as $term) {
            if (!in_array($term->slug, $options, true)) {
                continue;
            }
            $option_label = (string) apply_filters('woocommerce_variation_option_name', $term->name, $term, $attribute, $product);
            $is_selected  = ($selected_slug !== '' && $selected_slug === $term->slug);
            $items_html  .= lx_woo_build_swatch_item_html($swatch_type, $term->slug, $option_label, $is_selected, (int) $term->term_id);
        }
    } else {
        $is_sanitized_selected = (sanitize_title($selected_raw) === $selected_raw);

        foreach ($options as $option) {
            $option_str   = (string) $option;
            $option_label = (string) apply_filters('woocommerce_variation_option_name', $option_str, null, $attribute, $product);
            $is_selected  = $selected_raw !== '' && (
                $is_sanitized_selected
                    ? ($selected_raw === sanitize_title($option_str))
                    : ($selected_raw === $option_str)
            );
            $items_html .= lx_woo_build_swatch_item_html($swatch_type, $option_str, $option_label, $is_selected, 0);
        }
    }

    if ($items_html === '') {
        return $html;
    }

    $attr_slug  = sanitize_title($attribute);
    $attr_label = wc_attribute_label($attribute, $product);

    $swatches_ul = '<ul class="variable-items-wrapper ' . lx_woo_swatch_esc($swatch_type) . '-variable-items-wrapper lx-variable-items-wrapper"'
        . ' data-attribute_name="attribute_' . lx_woo_swatch_esc($attr_slug) . '"'
        . ' role="radiogroup"'
        . ' aria-label="' . lx_woo_swatch_esc($attr_label) . '">'
        . $items_html
        . '</ul>';

    $select_html = lx_woo_mark_raw_variation_select($html);

    return $swatches_ul . $select_html;
}
add_filter('woocommerce_dropdown_variation_attribute_options_html', 'lx_woo_render_variation_swatches_html', 20, 2);

/**
 * Enqueue theme-owned variation swatches JS and prevent legacy plugin asset conflicts.
 */
function lx_woo_enqueue_variation_swatches() {
    wp_dequeue_script('woo-variation-swatches');
    wp_deregister_script('woo-variation-swatches');
    wp_dequeue_style('woo-variation-swatches');
    wp_deregister_style('woo-variation-swatches');
    wp_dequeue_script('woo-variation-swatches-pro');
    wp_deregister_script('woo-variation-swatches-pro');
    wp_dequeue_style('woo-variation-swatches-pro');
    wp_deregister_style('woo-variation-swatches-pro');

    $script_path = LX_WOO_PATH . 'assets/js/variation-swatches.js';
    $script_url  = LX_WOO_URL . 'assets/js/variation-swatches.js';
    $version     = file_exists($script_path) ? filemtime($script_path) : CHILD_THEME_VERSION;

    wp_enqueue_script(
        'lx-woo-variation-swatches',
        $script_url,
        ['jquery'],
        $version,
        true
    );
}
add_action('wp_enqueue_scripts', 'lx_woo_enqueue_variation_swatches', 100);

/**
 * Disable legacy WVS frontend rendering if the plugin is still active on an old site.
 */
function lx_woo_disable_legacy_wvs_frontend() {
    if (function_exists('woo_variation_swatches')) {
        $instance = woo_variation_swatches();
        if (is_object($instance) && method_exists($instance, 'get_frontend')) {
            $frontend = $instance->get_frontend();
            if (is_object($frontend)) {
                remove_filter('woocommerce_dropdown_variation_attribute_options_html', [$frontend, 'variation_attribute_options_html'], 200);
            }
        }
    }
}
add_action('init', 'lx_woo_disable_legacy_wvs_frontend', 99);

// ── WP Admin: Native Attribute Types & Swatch Term Meta ──────────────────────

/**
 * Register Button / Color / Image attribute types in WooCommerce > Attributes.
 *
 * @param array $types Existing attribute types.
 * @return array
 */
function lx_woo_register_attribute_types($types) {
    $types['select'] = __('Chọn mặc định (Nút bấm)', 'lx-landing');
    $types['button'] = __('Nút bấm (Button)', 'lx-landing');
    $types['color']  = __('Màu sắc (Color)', 'lx-landing');
    $types['image']  = __('Hình ảnh (Image)', 'lx-landing');
    return $types;
}
add_filter('product_attributes_type_selector', 'lx_woo_register_attribute_types');

/**
 * Render term selector in Product Edit > Attributes metabox for custom attribute types.
 *
 * @param object               $attribute_taxonomy Attribute taxonomy object.
 * @param int                  $i                  Attribute index.
 * @param WC_Product_Attribute $attribute          Product attribute object.
 */
function lx_woo_render_admin_product_option_terms($attribute_taxonomy, $i, $attribute) {
    if (!is_object($attribute_taxonomy) || empty($attribute_taxonomy->attribute_type)) {
        return;
    }

    if (!in_array($attribute_taxonomy->attribute_type, ['button', 'color', 'image'], true)) {
        return;
    }

    $attribute_orderby = !empty($attribute_taxonomy->attribute_orderby) ? $attribute_taxonomy->attribute_orderby : 'name';
    $term_limit        = absint(apply_filters('woocommerce_admin_terms_metabox_datalimit', 50));
    $selected_terms    = $attribute->get_terms();
    $idx_esc           = lx_woo_swatch_esc($i);
    $taxonomy_esc      = lx_woo_swatch_esc($attribute->get_taxonomy());
    $placeholder_esc   = lx_woo_swatch_esc(__('Chọn giá trị', 'lx-landing'));
    ?>
    <select multiple="multiple"
            data-minimum_input_length="0"
            data-limit="<?php echo lx_woo_swatch_esc($term_limit); ?>"
            data-return_id="id"
            data-placeholder="<?php echo $placeholder_esc; ?>"
            data-orderby="<?php echo lx_woo_swatch_esc($attribute_orderby); ?>"
            class="multiselect attribute_values wc-taxonomy-term-search"
            name="attribute_values[<?php echo $idx_esc; ?>][]"
            data-taxonomy="<?php echo $taxonomy_esc; ?>">
        <?php
        if (!empty($selected_terms)) {
            foreach ($selected_terms as $selected_term) {
                $term_name = apply_filters('woocommerce_product_attribute_term_name', $selected_term->name, $selected_term);
                echo '<option value="' . lx_woo_swatch_esc($selected_term->term_id) . '" selected="selected">'
                    . lx_woo_swatch_esc($term_name)
                    . '</option>';
            }
        }
        ?>
    </select>
    <button class="button plus select_all_attributes"><?php echo lx_woo_swatch_esc(__('Chọn tất cả', 'lx-landing')); ?></button>
    <button class="button minus select_no_attributes"><?php echo lx_woo_swatch_esc(__('Bỏ chọn tất cả', 'lx-landing')); ?></button>
    <button class="button fr plus add_new_attribute"><?php echo lx_woo_swatch_esc(__('Thêm mới', 'lx-landing')); ?></button>
    <?php
}
add_action('woocommerce_product_option_terms', 'lx_woo_render_admin_product_option_terms', 10, 3);

/**
 * Attach add/edit form fields & list columns for Color/Image attribute taxonomies in Admin.
 */
function lx_woo_init_admin_attribute_term_fields() {
    if (!is_admin() || !function_exists('wc_get_attribute_taxonomies')) {
        return;
    }

    $taxonomies = wc_get_attribute_taxonomies();
    if (empty($taxonomies) || !is_array($taxonomies)) {
        return;
    }

    foreach ($taxonomies as $tax) {
        if (empty($tax->attribute_name) || empty($tax->attribute_type)) {
            continue;
        }
        if ($tax->attribute_type !== 'color' && $tax->attribute_type !== 'image') {
            continue;
        }

        $taxonomy = wc_attribute_taxonomy_name($tax->attribute_name);

        if ($tax->attribute_type === 'color') {
            add_action($taxonomy . '_add_form_fields', 'lx_woo_admin_color_add_field');
            add_action($taxonomy . '_edit_form_fields', 'lx_woo_admin_color_edit_field', 10, 1);
            add_filter('manage_edit-' . $taxonomy . '_columns', 'lx_woo_admin_swatch_column_header');
            add_filter('manage_' . $taxonomy . '_custom_column', 'lx_woo_admin_color_column_content', 10, 3);
        } elseif ($tax->attribute_type === 'image') {
            add_action($taxonomy . '_add_form_fields', 'lx_woo_admin_image_add_field');
            add_action($taxonomy . '_edit_form_fields', 'lx_woo_admin_image_edit_field', 10, 1);
            add_filter('manage_edit-' . $taxonomy . '_columns', 'lx_woo_admin_swatch_column_header');
            add_filter('manage_' . $taxonomy . '_custom_column', 'lx_woo_admin_image_column_content', 10, 3);
        }
    }
}
add_action('admin_init', 'lx_woo_init_admin_attribute_term_fields');

/**
 * Render Color field on Add Term screen.
 */
function lx_woo_admin_color_add_field() {
    ?>
    <div class="form-field lx-swatch-field-wrap">
        <label for="lx_product_attribute_color"><?php echo lx_woo_swatch_esc(__('Màu sắc (Swatch)', 'lx-landing')); ?></label>
        <input type="text" name="product_attribute_color" id="lx_product_attribute_color" class="lx-swatch-color-picker" value="" />
        <p class="description"><?php echo lx_woo_swatch_esc(__('Chọn màu hiển thị cho biến thể này trên trang sản phẩm.', 'lx-landing')); ?></p>
    </div>
    <?php
}

/**
 * Render Color field on Edit Term screen.
 *
 * @param WP_Term $term Term object.
 */
function lx_woo_admin_color_edit_field($term) {
    $color = lx_woo_get_term_swatch_color((int) $term->term_id);
    ?>
    <tr class="form-field lx-swatch-field-wrap">
        <th scope="row">
            <label for="lx_product_attribute_color"><?php echo lx_woo_swatch_esc(__('Màu sắc (Swatch)', 'lx-landing')); ?></label>
        </th>
        <td>
            <input type="text" name="product_attribute_color" id="lx_product_attribute_color" class="lx-swatch-color-picker" value="<?php echo lx_woo_swatch_esc($color); ?>" />
            <p class="description"><?php echo lx_woo_swatch_esc(__('Chọn màu hiển thị cho biến thể này trên trang sản phẩm.', 'lx-landing')); ?></p>
        </td>
    </tr>
    <?php
}

/**
 * Render Image field on Add Term screen.
 */
function lx_woo_admin_image_add_field() {
    $placeholder = function_exists('wc_placeholder_img_src') ? wc_placeholder_img_src('thumbnail') : '';
    ?>
    <div class="form-field lx-swatch-field-wrap">
        <label><?php echo lx_woo_swatch_esc(__('Hình ảnh (Swatch)', 'lx-landing')); ?></label>
        <div class="lx-swatch-image-picker" data-placeholder="<?php echo lx_woo_swatch_esc($placeholder); ?>">
            <div class="lx-swatch-image-preview" style="margin-bottom: 8px;">
                <?php if ($placeholder !== '') : ?>
                    <img src="<?php echo lx_woo_swatch_esc($placeholder); ?>" alt="" style="width: 60px; height: 60px; object-fit: cover; border: 1px solid #ccd0d4; border-radius: 4px;" />
                <?php endif; ?>
            </div>
            <input type="hidden" name="product_attribute_image" class="lx-swatch-image-id" value="" />
            <button type="button" class="button lx-swatch-upload-btn"><?php echo lx_woo_swatch_esc(__('Chọn ảnh', 'lx-landing')); ?></button>
            <button type="button" class="button lx-swatch-remove-btn" style="display: none;"><?php echo lx_woo_swatch_esc(__('Xóa ảnh', 'lx-landing')); ?></button>
        </div>
        <p class="description"><?php echo lx_woo_swatch_esc(__('Chọn ảnh đại diện cho biến thể này (khuyến nghị tỉ lệ 4:3 hoặc vuông).', 'lx-landing')); ?></p>
    </div>
    <?php
}

/**
 * Render Image field on Edit Term screen.
 *
 * @param WP_Term $term Term object.
 */
function lx_woo_admin_image_edit_field($term) {
    $img_id      = lx_woo_get_term_swatch_image_id((int) $term->term_id);
    $placeholder = function_exists('wc_placeholder_img_src') ? wc_placeholder_img_src('thumbnail') : '';
    $img_url     = $img_id > 0 ? wp_get_attachment_image_url($img_id, 'thumbnail') : $placeholder;
    ?>
    <tr class="form-field lx-swatch-field-wrap">
        <th scope="row">
            <label><?php echo lx_woo_swatch_esc(__('Hình ảnh (Swatch)', 'lx-landing')); ?></label>
        </th>
        <td>
            <div class="lx-swatch-image-picker" data-placeholder="<?php echo lx_woo_swatch_esc($placeholder); ?>">
                <div class="lx-swatch-image-preview" style="margin-bottom: 8px;">
                    <?php if (!empty($img_url)) : ?>
                        <img src="<?php echo lx_woo_swatch_esc($img_url); ?>" alt="" style="width: 60px; height: 60px; object-fit: cover; border: 1px solid #ccd0d4; border-radius: 4px;" />
                    <?php endif; ?>
                </div>
                <input type="hidden" name="product_attribute_image" class="lx-swatch-image-id" value="<?php echo $img_id > 0 ? lx_woo_swatch_esc($img_id) : ''; ?>" />
                <button type="button" class="button lx-swatch-upload-btn"><?php echo lx_woo_swatch_esc(__('Chọn ảnh', 'lx-landing')); ?></button>
                <button type="button" class="button lx-swatch-remove-btn" style="<?php echo $img_id > 0 ? '' : 'display: none;'; ?>"><?php echo lx_woo_swatch_esc(__('Xóa ảnh', 'lx-landing')); ?></button>
            </div>
            <p class="description"><?php echo lx_woo_swatch_esc(__('Chọn ảnh đại diện cho biến thể này (khuyến nghị tỉ lệ 4:3 hoặc vuông).', 'lx-landing')); ?></p>
        </td>
    </tr>
    <?php
}

/**
 * Add Swatch preview column header to attribute term list tables.
 *
 * @param array $columns Existing columns.
 * @return array
 */
function lx_woo_admin_swatch_column_header($columns) {
    $new_columns = [];
    foreach ($columns as $key => $label) {
        $new_columns[$key] = $label;
        if ($key === 'cb') {
            $new_columns['lx_swatch_preview'] = __('Swatch', 'lx-landing');
        }
    }
    if (!isset($new_columns['lx_swatch_preview'])) {
        $new_columns['lx_swatch_preview'] = __('Swatch', 'lx-landing');
    }
    return $new_columns;
}

/**
 * Render Color swatch preview column content.
 *
 * @param string $content     Default column content.
 * @param string $column_name Column slug.
 * @param int    $term_id     Term ID.
 * @return string
 */
function lx_woo_admin_color_column_content($content, $column_name, $term_id) {
    if ($column_name !== 'lx_swatch_preview') {
        return $content;
    }
    $color = lx_woo_get_term_swatch_color((int) $term_id);
    if ($color === '') {
        return '—';
    }
    return '<span style="display:inline-block;width:24px;height:24px;border-radius:4px;border:1px solid #cbd5e1;background-color:' . lx_woo_swatch_esc($color) . ';"></span>';
}

/**
 * Render Image swatch preview column content.
 *
 * @param string $content     Default column content.
 * @param string $column_name Column slug.
 * @param int    $term_id     Term ID.
 * @return string
 */
function lx_woo_admin_image_column_content($content, $column_name, $term_id) {
    if ($column_name !== 'lx_swatch_preview') {
        return $content;
    }
    $img_id  = lx_woo_get_term_swatch_image_id((int) $term_id);
    $img_url = $img_id > 0 ? wp_get_attachment_image_url($img_id, 'thumbnail') : '';
    if (empty($img_url)) {
        return '—';
    }
    return '<img src="' . lx_woo_swatch_esc($img_url) . '" alt="" style="width:36px;height:36px;object-fit:cover;border-radius:4px;border:1px solid #cbd5e1;" />';
}

/**
 * Save swatch term meta (`product_attribute_color` and `product_attribute_image`).
 *
 * @param int    $term_id  Term ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy slug.
 */
function lx_woo_save_admin_swatch_term_meta($term_id, $tt_id, $taxonomy) {
    if (strpos((string) $taxonomy, 'pa_') !== 0) {
        return;
    }
    if (!current_user_can('manage_product_terms') && !current_user_can('manage_categories')) {
        return;
    }

    if (isset($_POST['product_attribute_color'])) {
        $hex = lx_woo_swatch_sanitize_hex(wp_unslash($_POST['product_attribute_color']));
        if ($hex !== '') {
            update_term_meta($term_id, 'product_attribute_color', $hex);
        } else {
            delete_term_meta($term_id, 'product_attribute_color');
        }
    }

    if (isset($_POST['product_attribute_image'])) {
        $img_id = absint($_POST['product_attribute_image']);
        if ($img_id > 0) {
            update_term_meta($term_id, 'product_attribute_image', $img_id);
        } else {
            delete_term_meta($term_id, 'product_attribute_image');
        }
    }
}
add_action('created_term', 'lx_woo_save_admin_swatch_term_meta', 10, 3);
add_action('edited_term', 'lx_woo_save_admin_swatch_term_meta', 10, 3);

/**
 * Enqueue WP Color Picker / Media Uploader on product attribute term pages.
 *
 * @param string $hook Current admin screen hook.
 */
function lx_woo_admin_swatch_assets($hook) {
    if ($hook !== 'edit-tags.php' && $hook !== 'term.php') {
        return;
    }
    $taxonomy = isset($_GET['taxonomy']) ? sanitize_key(wp_unslash($_GET['taxonomy'])) : '';
    if (strpos($taxonomy, 'pa_') !== 0) {
        return;
    }

    $type = lx_woo_get_attribute_swatch_type($taxonomy);
    if ($type !== 'color' && $type !== 'image') {
        return;
    }

    if ($type === 'color') {
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
    } else {
        wp_enqueue_media();
    }

    $inline_js = "
    jQuery(function($){
        if ($.fn.wpColorPicker) {
            $('.lx-swatch-color-picker').wpColorPicker();
        }
        var mediaFrame;
        $(document).on('click', '.lx-swatch-upload-btn', function(e){
            e.preventDefault();
            var \$wrap = $(this).closest('.lx-swatch-image-picker');
            if (mediaFrame) {
                mediaFrame.lxTargetWrap = \$wrap;
                mediaFrame.open();
                return;
            }
            mediaFrame = wp.media({
                title: '" . lx_woo_swatch_esc(__('Chọn ảnh biến thể', 'lx-landing')) . "',
                button: { text: '" . lx_woo_swatch_esc(__('Sử dụng ảnh này', 'lx-landing')) . "' },
                multiple: false
            });
            mediaFrame.lxTargetWrap = \$wrap;
            mediaFrame.on('select', function(){
                var attachment = mediaFrame.state().get('selection').first().toJSON();
                var \$target = mediaFrame.lxTargetWrap;
                var imgUrl = (attachment.sizes && attachment.sizes.thumbnail) ? attachment.sizes.thumbnail.url : attachment.url;
                \$target.find('.lx-swatch-image-id').val(attachment.id);
                \$target.find('.lx-swatch-image-preview').html('<img src=\"' + imgUrl + '\" alt=\"\" style=\"width:60px;height:60px;object-fit:cover;border:1px solid #ccd0d4;border-radius:4px;\" />');
                \$target.find('.lx-swatch-remove-btn').show();
            });
            mediaFrame.open();
        });
        $(document).on('click', '.lx-swatch-remove-btn', function(e){
            e.preventDefault();
            var \$wrap = $(this).closest('.lx-swatch-image-picker');
            var placeholder = \$wrap.data('placeholder') || '';
            \$wrap.find('.lx-swatch-image-id').val('');
            if (placeholder) {
                \$wrap.find('.lx-swatch-image-preview').html('<img src=\"' + placeholder + '\" alt=\"\" style=\"width:60px;height:60px;object-fit:cover;border:1px solid #ccd0d4;border-radius:4px;\" />');
            } else {
                \$wrap.find('.lx-swatch-image-preview').empty();
            }
            $(this).hide();
        });
        $(document).ajaxComplete(function(event, xhr, settings){
            if (settings && settings.data && typeof settings.data === 'string' && settings.data.indexOf('action=add-tag') !== -1) {
                $('.lx-swatch-image-picker .lx-swatch-remove-btn').trigger('click');
                if ($.fn.wpColorPicker) {
                    $('.lx-swatch-color-picker').val('').trigger('change');
                }
            }
        });
    });
    ";
    wp_add_inline_script('jquery', $inline_js);
}
add_action('admin_enqueue_scripts', 'lx_woo_admin_swatch_assets');
