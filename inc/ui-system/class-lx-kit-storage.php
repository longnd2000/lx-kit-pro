<?php
/**
 * LX Kit Pro — Native Storage Layer (Zero ACF Pro Dependency)
 *
 * Đọc/ghi trực tiếp từ wp_options (chuẩn prefix options_{name} + hậu tố Polylang _{lang})
 * và wp_postmeta để tương thích 100% dữ liệu cũ lẫn các hệ thống khác mà không cần ACF Pro.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Kit_Storage
{
    /**
     * Cache định nghĩa field theo name và key để format dữ liệu chuẩn.
     *
     * @var array<string, array>
     */
    private static $fields_by_name = [];
    private static $fields_by_key  = [];

    /**
     * Đăng ký metadata của 1 danh sách field (đệ quy cả sub_fields).
     *
     * @param array $fields
     */
    public static function register_fields($fields)
    {
        if (!is_array($fields)) {
            return;
        }
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            if (!empty($field['key'])) {
                self::$fields_by_key[$field['key']] = $field;
            }
            if (!empty($field['name'])) {
                self::$fields_by_name[$field['name']] = $field;
            }
            if (!empty($field['sub_fields']) && is_array($field['sub_fields'])) {
                self::register_fields($field['sub_fields']);
            }
        }
    }

    /**
     * Lấy định nghĩa field theo key hoặc name.
     *
     * @param string $selector
     * @return array|null
     */
    public static function get_field_def($selector)
    {
        $selector = (string) $selector;
        if (isset(self::$fields_by_key[$selector])) {
            return self::$fields_by_key[$selector];
        }
        if (isset(self::$fields_by_name[$selector])) {
            return self::$fields_by_name[$selector];
        }
        return null;
    }

    /**
     * Chuẩn hóa $post_id: trả về 'options' nếu là option page, hoặc int ID nếu là post.
     *
     * @param mixed $post_id
     * @return string|int
     */
    public static function normalize_post_id($post_id = false)
    {
        if ($post_id === 'option' || $post_id === 'options') {
            return 'options';
        }
        if (is_numeric($post_id) && (int) $post_id > 0) {
            return (int) $post_id;
        }
        if (is_object($post_id) && isset($post_id->ID)) {
            return (int) $post_id->ID;
        }
        $current = get_the_ID();
        return $current ? (int) $current : 0;
    }

    /**
     * Đọc giá trị thô từ wp_options hoặc wp_postmeta.
     *
     * @param string|int $target 'options' hoặc post ID.
     * @param string     $meta_key
     * @param mixed      $default
     * @return mixed
     */
    public static function read_raw($target, $meta_key, $default = null)
    {
        if ($target === 'options') {
            $sentinel = '__lx_kit_missing__';
            $val      = get_option('options_' . $meta_key, $sentinel);
            return ($val === $sentinel) ? $default : $val;
        }

        $pid = (int) $target;
        if ($pid <= 0) {
            return $default;
        }
        if (!metadata_exists('post', $pid, $meta_key)) {
            return $default;
        }
        return get_post_meta($pid, $meta_key, true);
    }

    /**
     * Ghi giá trị thô vào wp_options hoặc wp_postmeta.
     *
     * @param string|int $target
     * @param string     $meta_key
     * @param mixed      $value
     */
    public static function write_raw($target, $meta_key, $value)
    {
        if ($target === 'options') {
            update_option('options_' . $meta_key, $value, false);
            return;
        }

        $pid = (int) $target;
        if ($pid > 0) {
            update_post_meta($pid, $meta_key, $value);
        }
    }

    /**
     * Xóa key khỏi wp_options hoặc wp_postmeta.
     *
     * @param string|int $target
     * @param string     $meta_key
     */
    public static function delete_raw($target, $meta_key)
    {
        if ($target === 'options') {
            delete_option('options_' . $meta_key);
            return;
        }
        $pid = (int) $target;
        if ($pid > 0) {
            delete_post_meta($pid, $meta_key);
        }
    }

    /**
     * Lấy giá trị field đã format (hỗ trợ repeater, group, image, gallery, file, link, boolean...).
     *
     * @param string     $selector  Tên field hoặc field key.
     * @param mixed      $post_id   Post ID hoặc 'option'/'options'.
     * @param array|null $field_def Định nghĩa field (tùy chọn).
     * @param string     $prefix    Tiền tố key khi đọc lồng nhau.
     * @return mixed
     */
    public static function get_field($selector, $post_id = false, $field_def = null, $prefix = '')
    {
        if ($field_def === null) {
            $field_def = self::get_field_def($selector);
        }

        $name = ($field_def && !empty($field_def['name'])) ? (string) $field_def['name'] : (string) $selector;
        if ($name === '' && strpos((string) $selector, 'field_') === 0) {
            return null;
        }

        $target   = self::normalize_post_id($post_id);
        $meta_key = ($prefix !== '') ? ($prefix . '_' . $name) : $name;
        $type     = ($field_def && !empty($field_def['type'])) ? (string) $field_def['type'] : '';

        // 1. Repeater
        if ($type === 'repeater' && !empty($field_def['sub_fields'])) {
            $count_raw = self::read_raw($target, $meta_key, null);
            if ($count_raw === null) {
                return false;
            }
            // Nếu lưu dưới dạng serialized array trực tiếp
            if (is_array($count_raw)) {
                return self::format_repeater_array($count_raw, $field_def['sub_fields']);
            }
            $count = (int) $count_raw;
            if ($count <= 0) {
                return [];
            }
            $rows = [];
            for ($i = 0; $i < $count; $i++) {
                $row = [];
                foreach ($field_def['sub_fields'] as $sub) {
                    if (empty($sub['name'])) {
                        continue;
                    }
                    $row[$sub['name']] = self::get_field($sub['name'], $target, $sub, $meta_key . '_' . $i);
                }
                $rows[] = $row;
            }
            return $rows;
        }

        // 2. Group
        if ($type === 'group' && !empty($field_def['sub_fields'])) {
            $raw_group = self::read_raw($target, $meta_key, null);
            if (is_array($raw_group)) {
                return $raw_group;
            }
            $group_out = [];
            foreach ($field_def['sub_fields'] as $sub) {
                if (empty($sub['name'])) {
                    continue;
                }
                $group_out[$sub['name']] = self::get_field($sub['name'], $target, $sub, $meta_key);
            }
            return $group_out;
        }

        // 3. Field thông thường
        $raw = self::read_raw($target, $meta_key, null);
        if ($raw === null) {
            if ($field_def && array_key_exists('default_value', $field_def)) {
                $raw = $field_def['default_value'];
            } else {
                return ($type === 'true_false') ? false : null;
            }
        }

        return self::format_value($raw, $field_def);
    }

    /**
     * Format danh sách repeater nếu lưu dạng mảng.
     */
    private static function format_repeater_array($rows, $sub_fields)
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = [];
            foreach ($sub_fields as $sub) {
                if (empty($sub['name'])) {
                    continue;
                }
                $sn  = $sub['name'];
                $val = array_key_exists($sn, $row) ? $row[$sn] : ($sub['default_value'] ?? null);
                if (($sub['type'] ?? '') === 'repeater' && is_array($val) && !empty($sub['sub_fields'])) {
                    $item[$sn] = self::format_repeater_array($val, $sub['sub_fields']);
                } else {
                    $item[$sn] = self::format_value($val, $sub);
                }
            }
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Format giá trị field theo kiểu (image, file, gallery, true_false, link, relationship...).
     *
     * @param mixed      $value
     * @param array|null $field_def
     * @return mixed
     */
    public static function format_value($value, $field_def = null)
    {
        if (!$field_def || empty($field_def['type'])) {
            return maybe_unserialize($value);
        }

        $type          = (string) $field_def['type'];
        $return_format = isset($field_def['return_format']) ? (string) $field_def['return_format'] : 'array';

        switch ($type) {
            case 'true_false':
                return !empty($value) && $value !== '0' && $value !== 'false';

            case 'number':
                if ($value === '' || $value === null) {
                    return '';
                }
                return is_numeric($value) ? (strpos((string) $value, '.') !== false ? (float) $value : (int) $value) : $value;

            case 'image':
                return self::format_attachment($value, $return_format, true);

            case 'file':
                return self::format_attachment($value, $return_format, false);

            case 'gallery':
                $ids = is_array($value) ? $value : maybe_unserialize($value);
                if (!is_array($ids) || empty($ids)) {
                    return [];
                }
                $out = [];
                foreach ($ids as $id) {
                    if (is_array($id) && !empty($id['ID'])) {
                        $id = (int) $id['ID'];
                    }
                    $fmt = self::format_attachment((int) $id, $return_format, true);
                    if (!empty($fmt)) {
                        $out[] = $fmt;
                    }
                }
                return $out;

            case 'link':
                $arr = maybe_unserialize($value);
                if (is_string($arr) && $arr !== '') {
                    $decoded = json_decode($arr, true);
                    if (is_array($decoded)) {
                        $arr = $decoded;
                    } else {
                        return ['title' => '', 'url' => $arr, 'target' => ''];
                    }
                }
                if (!is_array($arr)) {
                    return '';
                }
                return [
                    'title'  => isset($arr['title']) ? (string) $arr['title'] : '',
                    'url'    => isset($arr['url']) ? (string) $arr['url'] : '',
                    'target' => isset($arr['target']) ? (string) $arr['target'] : '',
                ];

            case 'checkbox':
                $arr = maybe_unserialize($value);
                return is_array($arr) ? $arr : [];

            case 'select':
                $val = maybe_unserialize($value);
                if (!empty($field_def['multiple'])) {
                    return is_array($val) ? $val : ($val !== '' && $val !== null ? [(string) $val] : []);
                }
                return $val;

            case 'relationship':
                $arr = maybe_unserialize($value);
                if (!is_array($arr) || empty($arr)) {
                    return [];
                }
                if ($return_format === 'object') {
                    return array_values(array_filter(array_map('get_post', array_map('intval', $arr))));
                }
                return array_values(array_filter(array_map('intval', $arr)));

            case 'post_object':
                $val = maybe_unserialize($value);
                if (!empty($field_def['multiple'])) {
                    $arr = is_array($val) ? $val : [];
                    if ($return_format === 'object') {
                        return array_values(array_filter(array_map('get_post', array_map('intval', $arr))));
                    }
                    return array_values(array_filter(array_map('intval', $arr)));
                }
                $id = is_object($val) && isset($val->ID) ? (int) $val->ID : (int) $val;
                if ($id <= 0) {
                    return '';
                }
                return ($return_format === 'object') ? get_post($id) : $id;

            case 'wysiwyg':
                return is_string($value) ? wpautop($value) : $value;

            default:
                return maybe_unserialize($value);
        }
    }

    /**
     * Format Attachment cho Image / File theo return_format ('array' | 'url' | 'id').
     *
     * @param mixed  $raw
     * @param string $return_format
     * @param bool   $is_image
     * @return mixed
     */
    private static function format_attachment($raw, $return_format = 'array', $is_image = true)
    {
        if (is_array($raw) && !empty($raw['ID'])) {
            if ($return_format === 'array') {
                return $raw;
            }
            if ($return_format === 'url') {
                return (string) ($raw['url'] ?? wp_get_attachment_url((int) $raw['ID']));
            }
            return (int) $raw['ID'];
        }

        if (is_string($raw) && (strpos($raw, 'http://') === 0 || strpos($raw, 'https://') === 0)) {
            if ($return_format === 'url') {
                return $raw;
            }
            if ($return_format === 'array') {
                return ['ID' => 0, 'id' => 0, 'url' => $raw, 'alt' => '', 'title' => '', 'sizes' => []];
            }
            return 0;
        }

        $id = (int) $raw;
        if ($id <= 0) {
            return ($return_format === 'id') ? 0 : '';
        }

        if ($return_format === 'id') {
            return $id;
        }

        $url = wp_get_attachment_url($id);
        if (!$url) {
            return '';
        }

        if ($return_format === 'url') {
            return (string) $url;
        }

        $alt   = (string) get_post_meta($id, '_wp_attachment_image_alt', true);
        $post  = get_post($id);
        $title = $post ? (string) $post->post_title : '';
        $sizes = [];
        $meta  = wp_get_attachment_metadata($id);

        if ($is_image) {
            foreach (['thumbnail', 'medium', 'medium_large', 'large', 'full'] as $sz) {
                $src = wp_get_attachment_image_src($id, $sz);
                if ($src) {
                    $sizes[$sz]             = $src[0];
                    $sizes[$sz . '-width']  = $src[1];
                    $sizes[$sz . '-height'] = $src[2];
                }
            }
        }

        return [
            'ID'       => $id,
            'id'       => $id,
            'title'    => $title,
            'filename' => basename((string) get_attached_file($id)),
            'url'      => (string) $url,
            'alt'      => $alt,
            'width'    => isset($meta['width']) ? (int) $meta['width'] : 0,
            'height'   => isset($meta['height']) ? (int) $meta['height'] : 0,
            'sizes'    => $sizes,
        ];
    }

    /**
     * Ghi giá trị field theo chuẩn phẳng ACF-compatible vào wp_options / wp_postmeta.
     *
     * @param string     $selector
     * @param mixed      $value
     * @param mixed      $post_id
     * @param array|null $field_def
     * @param string     $prefix
     * @return bool
     */
    public static function update_field($selector, $value, $post_id = false, $field_def = null, $prefix = '')
    {
        if ($field_def === null) {
            $field_def = self::get_field_def($selector);
        }

        $name = ($field_def && !empty($field_def['name'])) ? (string) $field_def['name'] : (string) $selector;
        if ($name === '') {
            return false;
        }

        $target   = self::normalize_post_id($post_id);
        $meta_key = ($prefix !== '') ? ($prefix . '_' . $name) : $name;
        $type     = ($field_def && !empty($field_def['type'])) ? (string) $field_def['type'] : '';

        // 1. Repeater -> ghi count + từng dòng phẳng + xóa dòng thừa cũ
        if ($type === 'repeater' && !empty($field_def['sub_fields'])) {
            $old_count = (int) self::read_raw($target, $meta_key, 0);
            $rows      = is_array($value) ? array_values($value) : [];
            $new_count = count($rows);

            self::write_raw($target, $meta_key, $new_count);

            foreach ($rows as $i => $row) {
                if (!is_array($row)) {
                    continue;
                }
                foreach ($field_def['sub_fields'] as $sub) {
                    if (empty($sub['name'])) {
                        continue;
                    }
                    $sub_name = $sub['name'];
                    $sub_val  = array_key_exists($sub_name, $row) ? $row[$sub_name] : ($sub['default_value'] ?? '');
                    self::update_field($sub_name, $sub_val, $target, $sub, $meta_key . '_' . $i);
                }
            }

            // Dọn các dòng cũ vượt quá $new_count
            if ($old_count > $new_count) {
                for ($i = $new_count; $i < $old_count; $i++) {
                    self::delete_repeater_row_keys($target, $meta_key . '_' . $i, $field_def['sub_fields']);
                }
            }

            return true;
        }

        // 2. Group -> ghi từng sub_field
        if ($type === 'group' && !empty($field_def['sub_fields'])) {
            $vals = is_array($value) ? $value : [];
            foreach ($field_def['sub_fields'] as $sub) {
                if (empty($sub['name'])) {
                    continue;
                }
                $sn  = $sub['name'];
                $sval = array_key_exists($sn, $vals) ? $vals[$sn] : ($sub['default_value'] ?? '');
                self::update_field($sn, $sval, $target, $sub, $meta_key);
            }
            return true;
        }

        // 3. Filter update_value giống cơ chế hook
        if ($field_def && !empty($field_def['key'])) {
            $value = apply_filters('lx_kit/update_value/key=' . $field_def['key'], $value, $target, $field_def);
        }
        $value = apply_filters('lx_kit/update_value/name=' . $name, $value, $target, $field_def ?: ['name' => $name]);

        // Chuẩn hóa value trước khi ghi
        if ($type === 'true_false') {
            $value = (!empty($value) && $value !== '0' && $value !== 'false') ? '1' : '0';
        } elseif ($type === 'image' || $type === 'file') {
            if (is_array($value) && isset($value['ID'])) {
                $value = (int) $value['ID'];
            }
        } elseif ($type === 'gallery') {
            if (is_string($value)) {
                $value = array_values(array_filter(array_map('intval', explode(',', $value))));
            } elseif (is_array($value)) {
                $value = array_values(array_filter(array_map(function ($item) {
                    return is_array($item) && isset($item['ID']) ? (int) $item['ID'] : (int) $item;
                }, $value)));
            } else {
                $value = [];
            }
        }

        self::write_raw($target, $meta_key, $value);
        return true;
    }

    /**
     * Dọn sạch meta keys của các dòng repeater bị xóa.
     */
    private static function delete_repeater_row_keys($target, $row_prefix, $sub_fields)
    {
        foreach ($sub_fields as $sub) {
            if (empty($sub['name'])) {
                continue;
            }
            $k = $row_prefix . '_' . $sub['name'];
            if (($sub['type'] ?? '') === 'repeater' && !empty($sub['sub_fields'])) {
                $sub_count = (int) self::read_raw($target, $k, 0);
                for ($j = 0; $j < $sub_count; $j++) {
                    self::delete_repeater_row_keys($target, $k . '_' . $j, $sub['sub_fields']);
                }
            }
            self::delete_raw($target, $k);
        }
    }
}

if (!function_exists('lx_kit_get_field')) {
    /**
     * Lấy giá trị field từ LX Kit Storage (hỗ trợ đa ngôn ngữ Polylang nếu có).
     *
     * @param string $selector
     * @param mixed  $post_id
     * @param bool   $multilingual
     * @return mixed
     */
    function lx_kit_get_field($selector, $post_id = false, $multilingual = false)
    {
        if ($multilingual && function_exists('pll_current_language') && function_exists('pll_default_language')) {
            $current_lang = pll_current_language();
            $default_lang = pll_default_language();
            if ($current_lang && $current_lang !== $default_lang) {
                $lang_selector = $selector . '_' . $current_lang;
                if (LX_Kit_Storage::get_field_def($lang_selector)) {
                    $lang_val = LX_Kit_Storage::get_field($lang_selector, $post_id);
                    return ($lang_val !== null) ? $lang_val : false;
                }
            }
        }

        return LX_Kit_Storage::get_field($selector, $post_id);
    }
}

if (!function_exists('lx_kit_update_field')) {
    /**
     * Cập nhật giá trị field qua LX Kit Storage.
     *
     * @param string $selector
     * @param mixed  $value
     * @param mixed  $post_id
     * @return bool
     */
    function lx_kit_update_field($selector, $value, $post_id = false)
    {
        return LX_Kit_Storage::update_field($selector, $value, $post_id);
    }
}
