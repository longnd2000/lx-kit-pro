# LX Kit Base Theme

Theme nền siêu nhẹ đi kèm **LX Kit Pro**, được thiết kế để:
- **Tối ưu tốc độ:** không Bootstrap, không jQuery thừa, CSS lõi ~5KB.
- **Không xung đột:** đồng bộ sẵn với biến CSS (`--jp-*`, `--lx-hf-*`), Header/Footer (`wp_body_open` / `wp_footer`), Page Builder và toàn bộ WooCommerce UI của LX Kit Pro.
- **Dễ tùy chỉnh:** lập trình viên có thể chỉnh trực tiếp trong theme mà không cần hiểu cấu trúc bên trong của LX Kit Pro.

## Nơi tùy chỉnh an toàn
- **CSS riêng:** `assets/css/custom.css` (tự nạp sau `style.css` và tự bust cache bằng `filemtime()`).
- **PHP / hooks / shortcodes riêng:** `inc/custom.php` (tự nạp trong `functions.php`).
- **Template:** chỉnh trực tiếp `index.php`, `single.php`, `archive.php`, `page.php`, `search.php`, `404.php`.
- **Ghi đè WooCommerce (nếu cần):** tạo thư mục `woocommerce/` trong theme như chuẩn WordPress.

## Lưu ý
- Khi kích hoạt LX Kit Pro, plugin chỉ **tự copy** theme này vào `wp-content/themes/lx-kit-base/` **nếu thư mục chưa tồn tại**. Mọi thay đổi của dev trong `wp-content/themes/lx-kit-base/` sẽ **không bao giờ bị ghi đè**.
- Header và Footer trong `header.php` / `footer.php` là bản dự phòng chuẩn ngữ nghĩa — khi bật Header/Footer của LX Kit Pro, plugin sẽ tự thay thế chúng qua class `.lx-hf-global-replace`.
