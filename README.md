# LX Kit Pro

Bộ công cụ hỗ trợ & mở rộng toàn diện cho **WordPress** và **WooCommerce** — độc lập hoàn toàn, không phụ thuộc ACF Pro, không can thiệp giao diện UI của theme, tương thích tốt với Flatsome, Elementor và LX Landing.

## Thông tin phiên bản & Yêu cầu hệ thống

| Thuộc tính | Giá trị |
| --- | --- |
| **Tên plugin** | LX Kit Pro |
| **Phiên bản hiện tại** | `1.0.0` |
| **WordPress yêu cầu** | `6.0` trở lên |
| **PHP yêu cầu** | `7.4` trở lên |
| **Text Domain** | `lx-landing` |
| **Tác giả** | [longnd2000](https://github.com/longnd2000) |
| **Giấy phép (License)** | [GNU General Public License v2.0 or later (GPL-2.0-or-later)](https://www.gnu.org/licenses/gpl-2.0.html) |

## Tính năng chính

- **Bảo mật & Giám sát**: Bảo mật hệ thống, quét mã độc mã nguồn & filesystem, khóa PIN cài đặt, nhật ký hoạt động (`Activity Log`), `LX Cerber`, truy cập khẩn cấp.
- **Quản trị & Tối ưu**: Tối ưu hiệu năng Admin (`Heartbeat`, Dashboard, Revisions), theo dõi dung lượng lưu trữ (`Disk Monitor`), giới hạn dung lượng ảnh upload, tối ưu ảnh, dọn dẹp Media, tương thích & import cấu hình LiteSpeed Cache, Smart Plugins.
- **Công cụ AI & Nội dung**: Tích hợp Gemini AI dùng chung (quét kiến thức nền website, tạo Post Demo, gợi ý Yoast SEO AI, tạo Mail Contact Form 7 bằng AI, dịch tự động Smart Translate).
- **Form, Lead & Tương tác**: Form Builder, Lead Inbox, Conversion Widgets, Chatbot AI & thu thập Lead.
- **Mở rộng WooCommerce** *(khi cài WooCommerce)*: Quản lý Đơn hàng & Sản phẩm nâng cao, Flash Sale, Affiliate, Ví điện tử (`LX Wallet`), Ticket hỗ trợ, Giỏ hàng AI, Đăng nhập Google, Thông báo Telegram, Địa chỉ Việt Nam 2 cấp, hóa đơn admin.
- **Tự động cập nhật (Self Auto-Updater)**: Tích hợp sẵn cơ chế tự kiểm tra và cập nhật plugin từ **GitHub Releases** hoặc **JSON Manifest URL** (`LX Kit Pro → Cập nhật Plugin`), hoạt động qua WP-Cron mỗi 12 giờ ngay cả khi bật chế độ khóa file `DISALLOW_FILE_MODS`.

## Cài đặt

1. Tải file `lx-kit-pro.zip` mới nhất tại trang [GitHub Releases](https://github.com/longnd2000/lx-kit-pro/releases/latest).
2. Trong trang quản trị WordPress, vào **Plugins → Add New → Upload Plugin**, chọn file `lx-kit-pro.zip` và bấm **Install Now → Activate Plugin**.
3. Sau khi cài đặt, các phiên bản mới sẽ được tự động cập nhật ngầm hoặc quản lý tại **LX Kit Pro → Cập nhật Plugin**.

## Quy trình phát hành bản cập nhật (Dành cho tác giả)

1. Cập nhật số phiên bản khớp nhau tại cả 2 vị trí trong `lx-kit-pro.php`:
   - Header `Version:` (được Auto-Updater và GitHub Actions dùng để so sánh phiên bản)
   - Hằng số `LX_KIT_PRO_VERSION`
2. Cập nhật mục **Lịch sử phiên bản (Changelog)** trong `README.md` (nếu cần).
3. Commit và push lên nhánh `main`:
   ```bash
   git add .
   git commit -m "Release v1.0.1"
   git push origin main
   ```
4. GitHub Actions (`.github/workflows/release.yml`) sẽ tự đọc số `Version:` trong `lx-kit-pro.php`. Nếu chưa có Release cho phiên bản đó, hệ thống tự động tạo tag `v1.0.1`, đóng gói `lx-kit-pro.zip` sạch và phát hành Release mới để toàn bộ website khách hàng tự cập nhật. *(Nếu chưa đổi `Version:`, push lên `main` sẽ bỏ qua không phát hành bản mới.)*

## Lịch sử phiên bản (Changelog)

### `1.0.0`
- Đóng gói hệ thống module cốt lõi (`inc/`) và mở rộng WooCommerce (`inc-woo/`) độc lập không cần ACF Pro.
- Bổ sung hệ thống Self Auto-Updater (`inc/plugin-updater.php`) và workflow tự động build Release (`lx-kit-pro.zip`) qua GitHub Actions.

## Giấy phép (License)

Plugin này được phân phối theo giấy phép **GNU General Public License v2.0 or later**.
Xem toàn văn giấy phép tại: https://www.gnu.org/licenses/gpl-2.0.html
