# Quản lý cây xanh Đại học Trà Vinh

Ứng dụng web nội bộ để quản lý hồ sơ cây, vị trí GPS, lịch chăm sóc và báo cáo sự cố trong khuôn viên TVU. Giao diện chạy bằng PHP 8.3 và Apache trong Docker; dữ liệu lưu ở MySQL bên ngoài container (mặc định là MySQL của XAMPP trên Windows).

Docker Compose chỉ khởi động dịch vụ web. Ứng dụng không tự tạo database, tài khoản đăng nhập hoặc dữ liệu cây mẫu.

## Chức năng

- **Quản lý cây:** hồ sơ, loài cây, khu vực, tình trạng, người phụ trách và tọa độ GPS.
- **Chăm sóc:** ghi nhận hoạt động và xem lịch sử chăm sóc.
- **Bản đồ:** Leaflet và nền OpenStreetMap; lấy ranh giới mảng xanh và cây `natural=tree` từ Overpass API.
- **Báo cáo sự cố:** gửi, theo dõi và xử lý báo cáo cây xanh.
- **Thống kê và quản trị:** thống kê hồ sơ; quản lý tài khoản, loài cây, khu vực và báo cáo.
- **Phân quyền:** quản trị viên quản lý toàn hệ thống; nhân viên xem cây được giao, cập nhật hồ sơ được phép và ghi lịch chăm sóc.

### Dữ liệu trên bản đồ

- Chỉ dùng các đa giác mảng xanh lấy từ OpenStreetMap; không tự vẽ đa giác thay thế khi OSM không có dữ liệu.
- Ưu tiên tọa độ cây `natural=tree` nếu OSM cung cấp. Khi chưa có điểm cây, các icon ước tính chỉ được tạo bên trong đa giác OSM và được ghi nhãn **Vị trí mô phỏng**; các icon này không phải số cây thực tế và không được lưu thành hồ sơ cây.
- Khoảng cách mô phỏng mặc định là 12 m, có thể chỉnh từ 8–40 m. Khi thu nhỏ bản đồ, mật độ icon giảm để hạn chế chồng lấn.
- Dữ liệu Overpass được cache tối đa 24 giờ. Nếu không truy cập được Overpass và không có cache phù hợp, bản đồ không hiển thị vùng hoặc vị trí mô phỏng.
- Cần Internet để tải Leaflet, bản đồ nền và dữ liệu Overpass. Bản đồ có ghi công OpenStreetMap.

## Yêu cầu

- Windows với Docker Desktop và Docker Compose.
- XAMPP MySQL đang chạy, hoặc một máy chủ MySQL có thể truy cập từ container.
- Database `cayxanh_db` đã có schema nền tương thích với ứng dụng. Repository này **không chứa bản dump tạo schema ban đầu**.

Các bảng nền cần có gồm `nguoi_dung`, `cay_xanh`, `loai_cay`, `khu_vuc` và `lich_su_cham_soc`.

## Cài đặt local trên Windows

### 1. Chuẩn bị database

1. Khởi động MySQL trong XAMPP.
2. Trong phpMyAdmin, chọn database `cayxanh_db` và xác nhận schema nền đã tồn tại.
3. Với database nền tương thích, chạy lần lượt các migration cần cho ứng dụng:
   - `CSDL.sql/001_nhat_ky_hoat_dong.sql`
   - `CSDL.sql/002_bao_cao_su_co.sql`
   - `CSDL.sql/004_ban_do_cay_xanh.sql`

`CSDL.sql/003_tai_bo_tri_cay_theo_vung_xanh.sql` là migration dữ liệu một lần cho dữ liệu mẫu cũ: nó sao lưu rồi thay đổi tọa độ GPS theo các điểm ước lượng cố định. Migration này **không cần cho bản đồ OSM hiện tại**; không chạy trên production hoặc database có tọa độ cần bảo toàn.

### 2. Cấu hình kết nối

Từ thư mục gốc của dự án, tạo `.env`:

```powershell
Copy-Item .env.example .env
```

Mở `.env` và đặt thông tin MySQL. Cấu hình mẫu dùng `host.docker.internal` để container kết nối tới XAMPP trên máy Windows, cổng `3306`, database `cayxanh_db`. Nếu MySQL dùng cổng hoặc tài khoản khác, cập nhật `DB_PORT`, `DB_USER` và `DB_PASSWORD`.

Không đưa `.env` hoặc mật khẩu thật lên Git. Giá trị mặc định tiện cho môi trường local không phù hợp cho production.

### 3. Khởi động ứng dụng

Mở Docker Desktop, sau đó chạy trong PowerShell từ thư mục dự án:

```powershell
docker compose up --build -d
docker compose ps
```

Mở <http://127.0.0.1:8081/login.php> và đăng nhập bằng tài khoản đã có trong database. Dự án không đặt mật khẩu mặc định và không tự tạo tài khoản. Nếu cổng 8081 đang được sử dụng, đổi `WEB_PORT` trong `.env`, rồi chạy lại `docker compose up --build -d`.

phpMyAdmin chỉ dùng để quản lý MySQL; ứng dụng kết nối trực tiếp tới MySQL, không kết nối qua giao diện phpMyAdmin.

## Cấu hình môi trường

| Biến | Giá trị local mẫu | Mục đích |
|---|---|---|
| `WEB_PORT` | `8081` | Cổng web trên máy Windows |
| `APP_ENV` | `development` | Môi trường chạy; production yêu cầu HTTPS |
| `SESSION_COOKIE_SECURE` | `false` | Đặt `true` khi triển khai HTTPS |
| `TRUSTED_PROXIES` | để trống | Danh sách IP proxy tin cậy, phân tách bằng dấu phẩy |
| `DB_HOST` | `host.docker.internal` | Địa chỉ MySQL nhìn từ container |
| `DB_PORT` | `3306` | Cổng MySQL |
| `DB_NAME` | `cayxanh_db` | Tên database |
| `DB_USER` | `root` | Tài khoản MySQL local mẫu |
| `DB_PASSWORD` | để trống | Mật khẩu MySQL local mẫu |

## Lệnh thường dùng

```powershell
docker compose ps
docker compose logs -f web
docker compose restart web
docker compose down
```

`docker compose down` chỉ dừng ứng dụng web; MySQL của XAMPP vẫn chạy độc lập. Nếu trang không tải được dữ liệu, xem log bằng `docker compose logs -f web`, rồi kiểm tra trạng thái MySQL và các biến `DB_*`.

## Production

- Dùng `APP_ENV=production`, `SESSION_COOKIE_SECURE=true` và HTTPS. Ứng dụng từ chối request production không được nhận diện là HTTPS.
- Nếu TLS kết thúc tại reverse proxy, đặt `TRUSTED_PROXIES` bằng IP chính xác của proxy. Proxy phải ghi đè `X-Forwarded-Proto`, không chuyển tiếp nguyên giá trị do client gửi.
- Cấu hình rõ `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` và `DB_PASSWORD`; dùng tài khoản MySQL riêng với quyền tối thiểu, không dùng `root`.
- Bảo vệ `.env`, không bật hiển thị lỗi PHP công khai, sao lưu database và kiểm tra khả năng khôi phục.
- Compose chỉ bind cổng web vào `127.0.0.1`; dùng reverse proxy HTTPS nếu cần truy cập từ mạng khác.

## Tài nguyên hình ảnh

- Ảnh chính là ảnh CC0 “Đại học Trà Vinh” của TruongVienNinh trên Wikimedia Commons; trang cần Internet để tải ảnh.
- Ảnh sinh viên hoạt động dưới tán cây được lưu tại `src/assets/tvu-green-walkway.jpg`, lấy từ [phóng sự ảnh của TVU](https://www.tvu.edu.vn/tin/phong-su-anh-nang-dong-giua-thien-nhien-khuon-vien-truong-truong-dai-hoc-tra-vinh) và ghi công Dương Ngọc Vân Khanh.

## Cấu trúc chính

```text
.
├── CSDL.sql/             # Migration database
├── docker/               # Tệp cần cho image PHP
├── docker-compose.yml
├── Dockerfile
├── .env.example
└── src/
    ├── admin.php
    ├── campus-map.js
    ├── config.php
    ├── map.php
    ├── map_data.php
    ├── map_tree_api.php
    ├── report.php
    ├── stats.php
    ├── trees.php
    └── assets/
```
