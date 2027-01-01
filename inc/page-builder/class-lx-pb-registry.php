<?php
/**
 * LX Page Builder — Block Registry, Schema Normalization, Sanitization & Validation
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_PB_Registry
{
    /** @var array<string, array> */
    private static $blocks = [];

    /** @var bool */
    private static $initialized = false;

    /** @var bool */
    private static $did_fire_register = false;

    public static function init()
    {
        if (self::$initialized) {
            return;
        }
        self::$initialized = true;

        add_action('init', [__CLASS__, 'fire_register_hook'], 25);
    }

    public static function fire_register_hook()
    {
        if (self::$did_fire_register) {
            return;
        }
        self::$did_fire_register = true;

        /**
         * Cho phép plugin hoặc theme khác đăng ký thêm Block code sẵn cho LX Page Builder.
         *
         * Ví dụ:
         * add_action('lx_kit_pb_register_blocks', function () {
         *     lx_kit_pb_register_block('my_block', [...]);
         * });
         */
        do_action('lx_kit_pb_register_blocks');
    }

    /**
     * Danh mục nhóm Block hiển thị ở thư viện bên trái.
     *
     * @return array<string, string>
     */
    public static function get_categories()
    {
        $categories = [
            'hero'       => __('Mở đầu (Hero)', 'lx-landing'),
            'content'    => __('Nội dung', 'lx-landing'),
            'social'     => __('Uy tín & Đánh giá', 'lx-landing'),
            'conversion' => __('Bảng giá & CTA', 'lx-landing'),
            'utility'    => __('Tiện ích / Khác', 'lx-landing'),
        ];

        return (array) apply_filters('lx_kit_pb_block_categories', $categories);
    }

    /**
     * Bộ icon Dashicons dùng chung cho picker và renderer.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function get_icon_presets()
    {
        return [
            ['value' => 'dashicons-star-filled',       'label' => 'Ngôi sao'],
            ['value' => 'dashicons-yes-alt',           'label' => 'Hoàn thành'],
            ['value' => 'dashicons-shield-alt',        'label' => 'Bảo mật'],
            ['value' => 'dashicons-performance',       'label' => 'Tốc độ'],
            ['value' => 'dashicons-chart-line',        'label' => 'Tăng trưởng'],
            ['value' => 'dashicons-chart-bar',         'label' => 'Thống kê'],
            ['value' => 'dashicons-groups',            'label' => 'Đội ngũ'],
            ['value' => 'dashicons-businessman',       'label' => 'Chuyên gia'],
            ['value' => 'dashicons-awards',            'label' => 'Giải thưởng'],
            ['value' => 'dashicons-lightbulb',         'label' => 'Ý tưởng'],
            ['value' => 'dashicons-admin-tools',       'label' => 'Công cụ'],
            ['value' => 'dashicons-admin-settings',    'label' => 'Cấu hình'],
            ['value' => 'dashicons-smartphone',        'label' => 'Mobile'],
            ['value' => 'dashicons-desktop',           'label' => 'Desktop'],
            ['value' => 'dashicons-cloud',             'label' => 'Cloud'],
            ['value' => 'dashicons-lock',              'label' => 'An toàn'],
            ['value' => 'dashicons-clock',             'label' => 'Nhanh chóng'],
            ['value' => 'dashicons-phone',             'label' => 'Hotline'],
            ['value' => 'dashicons-email-alt',         'label' => 'Email'],
            ['value' => 'dashicons-location',          'label' => 'Địa điểm'],
            ['value' => 'dashicons-cart',              'label' => 'Bán hàng'],
            ['value' => 'dashicons-money-alt',         'label' => 'Chi phí'],
            ['value' => 'dashicons-megaphone',         'label' => 'Chiến dịch'],
            ['value' => 'dashicons-heart',             'label' => 'Tận tâm'],
            ['value' => 'dashicons-thumbs-up',         'label' => 'Hài lòng'],
            ['value' => 'dashicons-format-chat',       'label' => 'Tư vấn'],
            ['value' => 'dashicons-search',            'label' => 'SEO'],
            ['value' => 'dashicons-superhero-alt',     'label' => 'Nổi bật'],
            ['value' => 'dashicons-layout',            'label' => 'Bố cục'],
            ['value' => 'dashicons-media-document',    'label' => 'Tài liệu'],
            ['value' => 'dashicons-calendar-alt',      'label' => 'Lịch hẹn'],
            ['value' => 'dashicons-flag',              'label' => 'Mục tiêu'],
        ];
    }

    /**
     * Đăng ký 1 block mới vào registry.
     *
     * @param string $slug
     * @param array  $config
     * @return bool
     */
    public static function register($slug, array $config)
    {
        $slug = sanitize_key($slug);
        if ($slug === '') {
            return false;
        }

        $styles = !empty($config['styles']) && is_array($config['styles']) ? $config['styles'] : ['default' => __('Mặc định', 'lx-landing')];
        $clean_styles = [];
        foreach ($styles as $style_key => $style_label) {
            $sk = sanitize_key((string) $style_key);
            if ($sk !== '') {
                $clean_styles[$sk] = is_array($style_label)
                    ? (string) ($style_label['label'] ?? $sk)
                    : (string) $style_label;
            }
        }
        if (empty($clean_styles)) {
            $clean_styles['default'] = __('Mặc định', 'lx-landing');
        }

        $style_keys    = array_keys($clean_styles);
        $default_style = isset($config['default_style']) && isset($clean_styles[$config['default_style']])
            ? (string) $config['default_style']
            : $style_keys[0];

        $fields = !empty($config['fields']) && is_array($config['fields'])
            ? self::normalize_fields($config['fields'])
            : [];

        self::$blocks[$slug] = [
            'slug'            => $slug,
            'label'           => !empty($config['label']) ? (string) $config['label'] : $slug,
            'category'        => !empty($config['category']) ? sanitize_key((string) $config['category']) : 'content',
            'icon'            => self::sanitize_dashicon(!empty($config['icon']) ? (string) $config['icon'] : 'dashicons-layout'),
            'description'     => !empty($config['description']) ? (string) $config['description'] : '',
            'styles'          => $clean_styles,
            'default_style'   => $default_style,
            'default_design'  => !empty($config['default_design']) && is_array($config['default_design'])
                ? self::sanitize_design($config['default_design'])
                : self::get_default_design(),
            'fields'          => $fields,
            'render_callback' => isset($config['render_callback']) && is_callable($config['render_callback'])
                ? $config['render_callback']
                : null,
            'template'        => !empty($config['template']) && is_string($config['template'])
                ? $config['template']
                : '',
            'order'           => isset($config['order']) ? (int) $config['order'] : 50,
        ];

        return true;
    }

    /**
     * Hủy đăng ký 1 block (nếu cần).
     *
     * @param string $slug
     * @return void
     */
    public static function unregister($slug)
    {
        $slug = sanitize_key($slug);
        unset(self::$blocks[$slug]);
    }

    /**
     * Lấy danh sách toàn bộ block đã đăng ký.
     *
     * @return array<string, array>
     */
    public static function get_all()
    {
        if (!self::$did_fire_register && did_action('init')) {
            self::fire_register_hook();
        }

        $blocks = apply_filters('lx_kit_pb_blocks', self::$blocks);
        if (!is_array($blocks)) {
            $blocks = self::$blocks;
        }

        uasort($blocks, function ($a, $b) {
            $oa = isset($a['order']) ? (int) $a['order'] : 50;
            $ob = isset($b['order']) ? (int) $b['order'] : 50;
            if ($oa === $ob) {
                return strcmp((string) ($a['label'] ?? ''), (string) ($b['label'] ?? ''));
            }
            return $oa <=> $ob;
        });

        return $blocks;
    }

    /**
     * Lấy 1 block theo slug.
     *
     * @param string $slug
     * @return array|null
     */
    public static function get($slug)
    {
        $all  = self::get_all();
        $slug = sanitize_key((string) $slug);
        return isset($all[$slug]) ? $all[$slug] : null;
    }

    /**
     * Xuất schema an toàn cho JS Studio (bỏ render_callback & đường dẫn template nội bộ).
     *
     * @return array<string, array>
     */
    public static function export_for_js()
    {
        $out = [];
        foreach (self::get_all() as $slug => $block) {
            $out[$slug] = [
                'slug'           => $block['slug'],
                'label'          => $block['label'],
                'category'       => $block['category'],
                'icon'           => $block['icon'],
                'description'    => $block['description'],
                'styles'         => $block['styles'],
                'default_style'  => $block['default_style'],
                'default_design' => $block['default_design'],
                'fields'         => $block['fields'],
                'default_data'   => self::get_default_data($slug),
            ];
        }
        return $out;
    }

    /**
     * Chuẩn hóa danh sách field schema.
     *
     * @param array $fields
     * @return array
     */
    private static function normalize_fields(array $fields)
    {
        $allowed_types = [
            'text', 'textarea', 'wysiwyg', 'url', 'email', 'number', 'range',
            'color', 'select', 'toggle', 'image', 'gallery', 'link', 'icon',
            'repeater', 'heading',
        ];

        $out = [];
        foreach ($fields as $f) {
            if (!is_array($f) || empty($f['name'])) {
                continue;
            }
            $type = !empty($f['type']) ? sanitize_key((string) $f['type']) : 'text';
            if (!in_array($type, $allowed_types, true)) {
                $type = 'text';
            }

            $item = [
                'name'        => sanitize_key((string) $f['name']),
                'label'       => !empty($f['label']) ? (string) $f['label'] : (string) $f['name'],
                'type'        => $type,
                'default'     => isset($f['default']) ? $f['default'] : self::empty_value_for_type($type),
                'placeholder' => isset($f['placeholder']) ? (string) $f['placeholder'] : '',
                'help'        => isset($f['help']) ? (string) $f['help'] : '',
                'required'    => !empty($f['required']),
            ];

            if (isset($f['rows'])) {
                $item['rows'] = max(2, min(14, (int) $f['rows']));
            }
            if (isset($f['min'])) {
                $item['min'] = (float) $f['min'];
            }
            if (isset($f['max'])) {
                $item['max'] = (float) $f['max'];
            }
            if (isset($f['step'])) {
                $item['step'] = (float) $f['step'];
            }
            if (isset($f['unit'])) {
                $item['unit'] = (string) $f['unit'];
            }
            if (isset($f['min_length'])) {
                $item['min_length'] = max(0, (int) $f['min_length']);
            }
            if (isset($f['max_length'])) {
                $item['max_length'] = max(1, (int) $f['max_length']);
            }
            if (isset($f['min_items'])) {
                $item['min_items'] = max(0, (int) $f['min_items']);
            }
            if (isset($f['max_items'])) {
                $item['max_items'] = max(1, (int) $f['max_items']);
            }
            if (!empty($f['pattern'])) {
                $item['pattern'] = (string) $f['pattern'];
            }
            if (!empty($f['pattern_message'])) {
                $item['pattern_message'] = (string) $f['pattern_message'];
            }
            if (!empty($f['choices']) && is_array($f['choices'])) {
                $item['choices'] = $f['choices'];
            }
            if (!empty($f['button_label'])) {
                $item['button_label'] = (string) $f['button_label'];
            }
            if (!empty($f['item_title_field'])) {
                $item['item_title_field'] = sanitize_key((string) $f['item_title_field']);
            }
            if (!empty($f['show_if']) && is_array($f['show_if'])) {
                $item['show_if'] = $f['show_if'];
            }
            if ($type === 'repeater' && !empty($f['fields']) && is_array($f['fields'])) {
                $item['fields'] = self::normalize_fields($f['fields']);
            }

            $out[] = $item;
        }

        return $out;
    }

    /**
     * Giá trị rỗng chuẩn theo loại field.
     *
     * @param string $type
     * @return mixed
     */
    private static function empty_value_for_type($type)
    {
        switch ($type) {
            case 'toggle':
                return false;
            case 'number':
            case 'range':
                return 0;
            case 'image':
                return ['id' => 0, 'url' => '', 'alt' => ''];
            case 'gallery':
            case 'repeater':
                return [];
            case 'link':
                return ['text' => '', 'url' => '', 'new_tab' => false];
            default:
                return '';
        }
    }

    /**
     * Giá trị mặc định cho phần thiết kế (Design tab) của mỗi block.
     *
     * @return array
     */
    public static function get_default_design()
    {
        return [
            'bg'             => 'default',
            'bg_custom'      => '',
            'padding_top'    => 'lg',
            'padding_bottom' => 'lg',
            'anchor_id'      => '',
            'css_class'      => '',
        ];
    }

    /**
     * Lấy dữ liệu mặc định của 1 block khi mới thêm vào trang.
     *
     * @param string $slug
     * @return array
     */
    public static function get_default_data($slug)
    {
        $block = self::get($slug);
        if (!$block) {
            return [];
        }
        return self::defaults_for_fields($block['fields']);
    }

    /**
     * Tạo mảng default cho tập field.
     *
     * @param array $fields
     * @return array
     */
    private static function defaults_for_fields(array $fields)
    {
        $data = [];
        foreach ($fields as $f) {
            if ($f['type'] === 'heading') {
                continue;
            }
            $data[$f['name']] = isset($f['default']) ? $f['default'] : self::empty_value_for_type($f['type']);
        }
        return $data;
    }

    /**
     * Tạo 1 block instance mới đầy đủ cấu trúc.
     *
     * @param string $slug
     * @param array  $overrides
     * @return array|null
     */
    public static function create_block_instance($slug, array $overrides = [])
    {
        $block = self::get($slug);
        if (!$block) {
            return null;
        }

        $instance = [
            'id'      => 'blk_' . substr(md5(uniqid((string) wp_rand(), true)), 0, 10),
            'type'    => $block['slug'],
            'style'   => $block['default_style'],
            'enabled' => true,
            'label'   => '',
            'design'  => $block['default_design'],
            'data'    => self::get_default_data($block['slug']),
        ];

        if (!empty($overrides['id'])) {
            $instance['id'] = $overrides['id'];
        }
        if (!empty($overrides['style'])) {
            $instance['style'] = $overrides['style'];
        }
        if (array_key_exists('enabled', $overrides)) {
            $instance['enabled'] = (bool) $overrides['enabled'];
        }
        if (!empty($overrides['label'])) {
            $instance['label'] = $overrides['label'];
        }
        if (!empty($overrides['design']) && is_array($overrides['design'])) {
            $instance['design'] = array_merge($instance['design'], $overrides['design']);
        }
        if (!empty($overrides['data']) && is_array($overrides['data'])) {
            $instance['data'] = array_merge($instance['data'], $overrides['data']);
        }

        return self::sanitize_block($instance);
    }

    /**
     * Sanitize thuộc tính thiết kế chung của block.
     *
     * @param array $design
     * @return array
     */
    public static function sanitize_design($design)
    {
        $defaults = self::get_default_design();
        if (!is_array($design)) {
            return $defaults;
        }

        $allowed_bgs = ['default', 'white', 'muted', 'dark', 'primary', 'custom'];
        $allowed_pad = ['none', 'sm', 'md', 'lg', 'xl'];

        $bg = isset($design['bg']) ? sanitize_key((string) $design['bg']) : $defaults['bg'];
        if (!in_array($bg, $allowed_bgs, true)) {
            $bg = 'default';
        }

        $pt = isset($design['padding_top']) ? sanitize_key((string) $design['padding_top']) : $defaults['padding_top'];
        if (!in_array($pt, $allowed_pad, true)) {
            $pt = 'lg';
        }

        $pb = isset($design['padding_bottom']) ? sanitize_key((string) $design['padding_bottom']) : $defaults['padding_bottom'];
        if (!in_array($pb, $allowed_pad, true)) {
            $pb = 'lg';
        }

        $anchor = isset($design['anchor_id']) ? sanitize_title((string) $design['anchor_id']) : '';

        $raw_class = isset($design['css_class']) ? (string) $design['css_class'] : '';
        $classes   = array_filter(array_map('sanitize_html_class', preg_split('/\s+/', trim($raw_class))));

        return [
            'bg'             => $bg,
            'bg_custom'      => isset($design['bg_custom']) ? self::sanitize_color($design['bg_custom']) : '',
            'padding_top'    => $pt,
            'padding_bottom' => $pb,
            'anchor_id'      => $anchor,
            'css_class'      => implode(' ', $classes),
        ];
    }

    /**
     * Sanitize 1 block instance theo schema đã đăng ký.
     *
     * @param mixed $raw_block
     * @return array|null
     */
    public static function sanitize_block($raw_block)
    {
        if (!is_array($raw_block) || empty($raw_block['type'])) {
            return null;
        }

        $type = sanitize_key((string) $raw_block['type']);
        $def  = self::get($type);
        if (!$def) {
            return null;
        }

        $id = isset($raw_block['id']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $raw_block['id']) : '';
        if (strlen($id) < 4) {
            $id = 'blk_' . substr(md5(uniqid((string) wp_rand(), true)), 0, 10);
        }
        if (strlen($id) > 40) {
            $id = substr($id, 0, 40);
        }

        $style = isset($raw_block['style']) ? sanitize_key((string) $raw_block['style']) : $def['default_style'];
        if (!isset($def['styles'][$style])) {
            $style = $def['default_style'];
        }

        $enabled = array_key_exists('enabled', $raw_block) ? self::to_bool($raw_block['enabled']) : true;
        $label   = isset($raw_block['label']) ? mb_substr(sanitize_text_field((string) $raw_block['label']), 0, 80) : '';
        $design  = self::sanitize_design(isset($raw_block['design']) ? $raw_block['design'] : []);

        $raw_data = isset($raw_block['data']) && is_array($raw_block['data']) ? $raw_block['data'] : [];
        $data     = self::sanitize_fields($raw_data, $def['fields']);

        return [
            'id'      => $id,
            'type'    => $type,
            'style'   => $style,
            'enabled' => $enabled,
            'label'   => $label,
            'design'  => $design,
            'data'    => $data,
        ];
    }

    /**
     * Sanitize đệ quy giá trị theo định nghĩa field.
     *
     * @param array $raw_data
     * @param array $fields
     * @return array
     */
    private static function sanitize_fields(array $raw_data, array $fields)
    {
        $clean = [];
        foreach ($fields as $f) {
            if ($f['type'] === 'heading') {
                continue;
            }
            $name = $f['name'];
            $val  = array_key_exists($name, $raw_data)
                ? $raw_data[$name]
                : (isset($f['default']) ? $f['default'] : self::empty_value_for_type($f['type']));

            $clean[$name] = self::sanitize_field_value($val, $f);
        }
        return $clean;
    }

    /**
     * Sanitize 1 giá trị field theo loại.
     *
     * @param mixed $val
     * @param array $field
     * @return mixed
     */
    private static function sanitize_field_value($val, array $field)
    {
        $type = $field['type'];

        switch ($type) {
            case 'text':
                return sanitize_text_field(is_scalar($val) ? (string) $val : '');

            case 'textarea':
                return sanitize_textarea_field(is_scalar($val) ? (string) $val : '');

            case 'wysiwyg':
                return wp_kses_post(is_scalar($val) ? (string) $val : '');

            case 'url':
                return esc_url_raw(trim(is_scalar($val) ? (string) $val : ''));

            case 'email':
                return sanitize_email(is_scalar($val) ? (string) $val : '');

            case 'number':
            case 'range':
                $num = is_numeric($val) ? (float) $val : (isset($field['default']) ? (float) $field['default'] : 0);
                if (isset($field['min']) && $num < (float) $field['min']) {
                    $num = (float) $field['min'];
                }
                if (isset($field['max']) && $num > (float) $field['max']) {
                    $num = (float) $field['max'];
                }
                return (floor($num) == $num) ? (int) $num : $num;

            case 'color':
                return self::sanitize_color($val);

            case 'select':
                $str = is_scalar($val) ? (string) $val : '';
                if (!empty($field['choices']) && is_array($field['choices']) && array_key_exists($str, $field['choices'])) {
                    return $str;
                }
                if (!empty($field['choices']) && is_array($field['choices'])) {
                    $keys = array_keys($field['choices']);
                    return isset($field['default']) && array_key_exists((string) $field['default'], $field['choices'])
                        ? (string) $field['default']
                        : (string) $keys[0];
                }
                return sanitize_text_field($str);

            case 'toggle':
                return self::to_bool($val);

            case 'image':
                if (is_numeric($val)) {
                    $id  = absint($val);
                    $url = $id ? wp_get_attachment_image_url($id, 'large') : '';
                    return ['id' => $id, 'url' => $url ? (string) $url : '', 'alt' => ''];
                }
                if (is_array($val)) {
                    $id  = isset($val['id']) ? absint($val['id']) : 0;
                    $url = isset($val['url']) ? esc_url_raw(trim((string) $val['url'])) : '';
                    if ($id > 0 && $url === '' && function_exists('wp_get_attachment_image_url')) {
                        $fetched = wp_get_attachment_image_url($id, 'large');
                        $url     = $fetched ? (string) $fetched : '';
                    }
                    $alt = isset($val['alt']) ? sanitize_text_field((string) $val['alt']) : '';
                    return ['id' => $id, 'url' => $url, 'alt' => $alt];
                }
                return ['id' => 0, 'url' => esc_url_raw(trim(is_string($val) ? $val : '')), 'alt' => ''];

            case 'gallery':
                $out = [];
                if (is_array($val)) {
                    $limit = isset($field['max_items']) ? (int) $field['max_items'] : 24;
                    foreach ($val as $img) {
                        if (count($out) >= $limit) {
                            break;
                        }
                        $sanitized = self::sanitize_field_value($img, ['type' => 'image']);
                        if (!empty($sanitized['url']) || !empty($sanitized['id'])) {
                            $out[] = $sanitized;
                        }
                    }
                }
                return $out;

            case 'link':
                if (!is_array($val)) {
                    return ['text' => '', 'url' => '', 'new_tab' => false];
                }
                $raw_url = isset($val['url']) ? trim((string) $val['url']) : '';
                if ($raw_url !== '' && $raw_url[0] === '#') {
                    $url = '#' . sanitize_title(substr($raw_url, 1));
                } elseif (strpos($raw_url, 'tel:') === 0 || strpos($raw_url, 'mailto:') === 0) {
                    $url = esc_url_raw($raw_url, ['http', 'https', 'tel', 'mailto']);
                } else {
                    $url = esc_url_raw($raw_url);
                }
                return [
                    'text'    => isset($val['text']) ? sanitize_text_field((string) $val['text']) : '',
                    'url'     => $url,
                    'new_tab' => isset($val['new_tab']) ? self::to_bool($val['new_tab']) : false,
                ];

            case 'icon':
                return self::sanitize_dashicon(is_scalar($val) ? (string) $val : '');

            case 'repeater':
                $rows = [];
                $sub_fields = !empty($field['fields']) && is_array($field['fields']) ? $field['fields'] : [];
                $limit = isset($field['max_items']) ? (int) $field['max_items'] : 30;
                if (is_array($val) && !empty($sub_fields)) {
                    foreach ($val as $row) {
                        if (!is_array($row) || count($rows) >= $limit) {
                            continue;
                        }
                        $rows[] = self::sanitize_fields($row, $sub_fields);
                    }
                }
                return $rows;

            default:
                return sanitize_text_field(is_scalar($val) ? (string) $val : '');
        }
    }

    /**
     * Kiểm tra quy tắc (validation rules) trên 1 block instance.
     *
     * @param array $block
     * @return array<int, array{block_id: string, block_label: string, field: string, label: string, message: string}>
     */
    public static function validate_block(array $block)
    {
        if (empty($block['enabled'])) {
            return [];
        }

        $def = self::get($block['type'] ?? '');
        if (!$def) {
            return [
                [
                    'block_id'    => (string) ($block['id'] ?? ''),
                    'block_label' => (string) ($block['label'] ?: ($block['type'] ?? '')),
                    'field'       => '_type',
                    'label'       => __('Loại Block', 'lx-landing'),
                    'message'     => __('Block này chưa được đăng ký trong hệ thống.', 'lx-landing'),
                ],
            ];
        }

        $block_label = !empty($block['label']) ? (string) $block['label'] : (string) $def['label'];
        $data        = isset($block['data']) && is_array($block['data']) ? $block['data'] : [];
        $errors      = [];

        self::validate_fields_list($block['id'] ?? '', $block_label, $data, $def['fields'], '', $errors);
        return $errors;
    }

    /**
     * Kiểm tra đệ quy danh sách field.
     *
     * @param string $block_id
     * @param string $block_label
     * @param array  $data
     * @param array  $fields
     * @param string $prefix
     * @param array  $errors
     * @return void
     */
    private static function validate_fields_list($block_id, $block_label, array $data, array $fields, $prefix, array &$errors)
    {
        foreach ($fields as $f) {
            if ($f['type'] === 'heading') {
                continue;
            }
            $name  = $f['name'];
            $path  = $prefix === '' ? $name : ($prefix . '.' . $name);
            $val   = array_key_exists($name, $data) ? $data[$name] : null;
            $label = $f['label'];
            $type  = $f['type'];

            $is_empty = self::is_field_empty($val, $type);

            if (!empty($f['required']) && $is_empty) {
                $errors[] = [
                    'block_id'    => $block_id,
                    'block_label' => $block_label,
                    'field'       => $path,
                    'label'       => $label,
                    'message'     => sprintf(__('Trường "%s" là bắt buộc.', 'lx-landing'), $label),
                ];
                continue;
            }

            if ($is_empty && empty($f['min_items'])) {
                continue;
            }

            if (in_array($type, ['text', 'textarea'], true) && is_string($val)) {
                $len = function_exists('mb_strlen') ? mb_strlen(trim($val)) : strlen(trim($val));
                if (isset($f['min_length']) && $len < $f['min_length']) {
                    $errors[] = [
                        'block_id'    => $block_id,
                        'block_label' => $block_label,
                        'field'       => $path,
                        'label'       => $label,
                        'message'     => sprintf(__('"%s" cần tối thiểu %d ký tự.', 'lx-landing'), $label, $f['min_length']),
                    ];
                }
                if (isset($f['max_length']) && $len > $f['max_length']) {
                    $errors[] = [
                        'block_id'    => $block_id,
                        'block_label' => $block_label,
                        'field'       => $path,
                        'label'       => $label,
                        'message'     => sprintf(__('"%s" không được vượt quá %d ký tự.', 'lx-landing'), $label, $f['max_length']),
                    ];
                }
                if (!empty($f['pattern'])) {
                    $rx = '/' . str_replace('/', '\/', (string) $f['pattern']) . '/u';
                    if (@preg_match($rx, $val) === 0) {
                        $errors[] = [
                            'block_id'    => $block_id,
                            'block_label' => $block_label,
                            'field'       => $path,
                            'label'       => $label,
                            'message'     => !empty($f['pattern_message'])
                                ? (string) $f['pattern_message']
                                : sprintf(__('"%s" chưa đúng định dạng quy định.', 'lx-landing'), $label),
                        ];
                    }
                }
            }

            if ($type === 'email' && is_string($val) && $val !== '' && !is_email($val)) {
                $errors[] = [
                    'block_id'    => $block_id,
                    'block_label' => $block_label,
                    'field'       => $path,
                    'label'       => $label,
                    'message'     => sprintf(__('"%s" không phải địa chỉ email hợp lệ.', 'lx-landing'), $label),
                ];
            }

            if (in_array($type, ['number', 'range'], true) && is_numeric($val)) {
                if (isset($f['min']) && (float) $val < $f['min']) {
                    $errors[] = [
                        'block_id'    => $block_id,
                        'block_label' => $block_label,
                        'field'       => $path,
                        'label'       => $label,
                        'message'     => sprintf(__('"%s" phải >= %s.', 'lx-landing'), $label, $f['min']),
                    ];
                }
                if (isset($f['max']) && (float) $val > $f['max']) {
                    $errors[] = [
                        'block_id'    => $block_id,
                        'block_label' => $block_label,
                        'field'       => $path,
                        'label'       => $label,
                        'message'     => sprintf(__('"%s" phải <= %s.', 'lx-landing'), $label, $f['max']),
                    ];
                }
            }

            if (in_array($type, ['repeater', 'gallery'], true)) {
                $rows  = is_array($val) ? $val : [];
                $count = count($rows);
                if (isset($f['min_items']) && $count < $f['min_items']) {
                    $errors[] = [
                        'block_id'    => $block_id,
                        'block_label' => $block_label,
                        'field'       => $path,
                        'label'       => $label,
                        'message'     => sprintf(__('"%s" cần tối thiểu %d mục.', 'lx-landing'), $label, $f['min_items']),
                    ];
                }
                if (isset($f['max_items']) && $count > $f['max_items']) {
                    $errors[] = [
                        'block_id'    => $block_id,
                        'block_label' => $block_label,
                        'field'       => $path,
                        'label'       => $label,
                        'message'     => sprintf(__('"%s" tối đa %d mục.', 'lx-landing'), $label, $f['max_items']),
                    ];
                }
                if ($type === 'repeater' && !empty($f['fields']) && is_array($f['fields'])) {
                    foreach ($rows as $idx => $row) {
                        if (is_array($row)) {
                            self::validate_fields_list(
                                $block_id,
                                $block_label,
                                $row,
                                $f['fields'],
                                $path . '[' . $idx . ']',
                                $errors
                            );
                        }
                    }
                }
            }
        }
    }

    /**
     * @param mixed  $val
     * @param string $type
     * @return bool
     */
    private static function is_field_empty($val, $type)
    {
        if ($val === null) {
            return true;
        }
        switch ($type) {
            case 'text':
            case 'textarea':
            case 'url':
            case 'email':
            case 'color':
            case 'select':
            case 'icon':
                return trim((string) $val) === '';
            case 'wysiwyg':
                return trim(wp_strip_all_tags((string) $val)) === '';
            case 'image':
                return !is_array($val) || (empty($val['url']) && empty($val['id']));
            case 'link':
                return !is_array($val) || trim((string) ($val['text'] ?? '')) === '' || trim((string) ($val['url'] ?? '')) === '';
            case 'gallery':
            case 'repeater':
                return !is_array($val) || count($val) === 0;
            default:
                return false;
        }
    }

    /**
     * Sanitize hex / empty color value.
     *
     * @param mixed $color
     * @return string
     */
    public static function sanitize_color($color)
    {
        $color = trim(is_scalar($color) ? (string) $color : '');
        if ($color === '') {
            return '';
        }
        if (preg_match('/^#([a-fA-F0-9]{3}|[a-fA-F0-9]{6}|[a-fA-F0-9]{8})$/', $color)) {
            return strtolower($color);
        }
        return '';
    }

    /**
     * @param string $icon
     * @return string
     */
    public static function sanitize_dashicon($icon)
    {
        $icon = trim((string) $icon);
        if ($icon === '') {
            return '';
        }
        if (preg_match('/^dashicons-[a-z0-9-]+$/', $icon)) {
            return $icon;
        }
        return 'dashicons-star-filled';
    }

    /**
     * @param mixed $val
     * @return bool
     */
    private static function to_bool($val)
    {
        if (is_bool($val)) {
            return $val;
        }
        if (is_numeric($val)) {
            return (int) $val !== 0;
        }
        $s = strtolower(trim((string) $val));
        return in_array($s, ['1', 'true', 'yes', 'on'], true);
    }
}

/**
 * Helper công khai để đăng ký Block vào LX Page Builder.
 *
 * @param string $slug
 * @param array  $config
 * @return bool
 */
function lx_kit_pb_register_block($slug, array $config)
{
    return LX_PB_Registry::register($slug, $config);
}
