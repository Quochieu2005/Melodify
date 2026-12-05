# Melodify Backend

Backend Laravel của Melodify: REST API cho `frontend/` và `Mobile/`, trang quản trị, kết nối MongoDB Atlas, gửi email, lưu media lên Cloudinary và xử lý thanh toán gói VIP.

## 1. Công nghệ và phiên bản

| Thành phần | Công nghệ |
|---|---|
| Framework | Laravel 13 |
| PHP | PHP 8.3 |
| Database | MongoDB Atlas |
| Laravel MongoDB | `mongodb/laravel-mongodb` 5.x |
| MongoDB driver | PHP extension `mongodb` + `mongodb/mongodb` |
| Media storage | Cloudinary |
| Mail | Gmail SMTP / Symfony Mailer |
| API docs | Swagger UI + OpenAPI 3.0.3 |
| Test | PHPUnit/Laravel Test |

## 2. Cấu trúc

```text
Backend/
├── app/
│   ├── Console/Commands/     # Lệnh artisan của dự án
│   ├── Http/Controllers/
│   │   ├── Api/              # API cho web và mobile
│   │   └── AdminController/  # Trang quản trị
│   ├── Http/Middleware/      # Xác thực, phân quyền
│   ├── Mail/                 # Email OTP, tài khoản quản trị
│   ├── Models/               # Model MongoDB
│   └── Services/             # Cloudinary, token, thanh toán, tìm kiếm, nhập nhạc
├── config/
├── database/mongodb/
├── resources/                # Blade và tài liệu API
├── routes/                   # api.php, web.php, console.php
├── docker/, Dockerfile       # Đóng gói để triển khai
└── tests/
```

## 3. Cài đặt từ đầu

```bash
cd Backend
composer install
copy .env.example .env
php artisan key:generate
php artisan config:clear
```

Kiểm tra PHP extension:

```bash
php -m | findstr mongodb
```

Package MongoDB Laravel cần cả PHP extension `mongodb`.

## 4. Cấu hình environment

Không ghi credentials thật vào README. Tạo `.env` từ `.env.example` rồi điền các nhóm cấu hình sau.

### 4.1 Application

```env
APP_NAME=Melodify
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000
```

Sau khi thay đổi `.env`:

```bash
php artisan config:clear
```

### 4.2 MongoDB Atlas

```env
DB_CONNECTION=mongodb
MONGODB_URI="mongodb+srv://USERNAME:PASSWORD@CLUSTER.mongodb.net/melodify?retryWrites=true&w=majority"
MONGODB_DATABASE=melodify
```

Trong Atlas cần:

1. Tạo cluster.
2. Tạo Database User.
3. Vào `Network Access` và allow IP máy chạy backend.
4. Dùng đúng connection string có database `melodify`.

Laravel đọc cấu hình tại [config/database.php](config/database.php). Connection MongoDB dùng:

```php
'mongodb' => [
    'driver' => 'mongodb',
    'dsn' => env('MONGODB_URI'),
    'database' => env('MONGODB_DATABASE', 'melodify'),
],
```

### 4.3 Cloudinary

```env
CLOUDINARY_CLOUD_NAME=your_cloud_name
CLOUDINARY_API_KEY=your_api_key
CLOUDINARY_API_SECRET=your_api_secret
CLOUDINARY_FOLDER=melodify
```

File cấu hình: [config/cloudinary.php](config/cloudinary.php).

`CLOUDINARY_API_SECRET` chỉ được dùng ở backend để tạo chữ ký upload. Không đưa biến này vào Next.js hoặc Expo.

### 4.4 CORS

```env
CORS_ALLOWED_ORIGINS=http://localhost:3000,http://localhost:8081
```

CORS được định nghĩa trong [config/cors.php](config/cors.php), áp dụng cho `api/*` và cho phép frontend/mobile gọi API trong môi trường phát triển.

### 4.5 Gmail SMTP

```env
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=your-email@gmail.com
MAIL_PASSWORD=your-gmail-app-password
MAIL_FROM_ADDRESS=your-email@gmail.com
MAIL_FROM_NAME=Melodify
```

Gmail phải bật 2-Step Verification và tạo App Password. Không sử dụng mật khẩu Gmail thông thường.

### 4.6 Dịch vụ khác

Tên biến đầy đủ nằm trong `.env.example`: Google/Facebook (đăng nhập), Twilio (mã qua điện thoại), MoMo, VNPAY, ZaloPay, SePay (thanh toán), YouTube, iTunes, NhacCuaTui, LRCLIB (nguồn nhạc và lời), `SEARCH_DRIVER` (tìm kiếm).

## 5. Database

```bash
php artisan mongodb:initialize
```

Tạo 49 collection và index. Chi tiết: [database/mongodb/README.md](database/mongodb/README.md). MongoDB không ép khóa ngoại; quan hệ được xử lý trong model, ràng buộc không trùng dựa vào unique index.

## 6. Chạy backend

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Để điện thoại trong cùng mạng gọi được: `composer dev:mobile`.

- API: `http://127.0.0.1:8000/api/v1`
- Kiểm tra kết nối: `http://127.0.0.1:8000/api/health`
- Quản trị: `http://127.0.0.1:8000/admin`

Tạo quản trị viên:

```bash
php artisan admin:create --role=super_admin
```

`super_admin` quản lý được tài khoản quản trị khác; `admin` chỉ làm được trong phạm vi quyền được cấp (`config/admin-permissions.php`).

## 7. Lệnh artisan của dự án

| Lệnh | Việc làm |
|---|---|
| `admin:create` | Tạo hoặc cập nhật tài khoản quản trị |
| `mongodb:initialize` | Tạo collection và index |
| `search:indexes` | Tạo index Atlas Search |
| `payments:expire-sepay` | Hủy đơn VIP SePay chưa trả sau 10 phút (lịch chạy mỗi phút) |
| `catalog:normalize-sort-orders` | Chuẩn hóa thứ tự playlist và chủ đề |
| `mail:test {email}` | Gửi email thử |

Lịch chạy tự động cần `php artisan schedule:work` hoặc cron gọi `schedule:run`.

## 8. Swagger API Docs

Tài liệu API nằm ngoài `public/`. Khi `APP_ENV=local` luôn mở; môi trường khác chỉ mở khi `API_DOCS_ENABLED=true`.

Local:

```env
API_DOCS_ENABLED=true
```

Production:

```env
APP_ENV=production
APP_DEBUG=false
API_DOCS_ENABLED=false
```

Khi tắt, `/api/docs` và `/api/docs/openapi.json` trả `404`.

Chạy server:

```bash
php artisan serve
```

Mở:

```text
http://127.0.0.1:8000/api/docs
```

Swagger UI dùng OpenAPI 3.0.3 và load spec từ `resources/api-docs/openapi.json` thông qua route tài liệu; file không nằm trong `public/`. Spec gồm `GET /api/health` và toàn bộ operation đang khai báo dưới `/api/v1`, được chia theo nhóm Auth, Music, Playlists, Favorites, Library, Uploads, Engagement, Charts, VIP Payments, Videos và các nhóm catalog/discovery.

Các thao tác cá nhân như tạo/sửa/xóa playlist, yêu thích, theo dõi, thư viện, upload và giao dịch VIP được đánh dấu Bearer bắt buộc. Các route đọc công khai hỗ trợ Bearer tùy chọn để cá nhân hóa. Callback MoMo, VNPay và ZaloPay không dùng Bearer; backend xác minh callback bằng chữ ký/dữ liệu từ cổng thanh toán.

Để đồng bộ tài liệu sau khi thêm route Laravel, chạy từ thư mục `Backend`:

```bash
python scripts/sync_openapi.py
```

Script lấy route trực tiếp từ `php artisan route:list --path=api/v1 --json`, giữ lại mô tả thủ công hiện có, bổ sung operation còn thiếu, path parameter và chính sách xác thực vào `resources/api-docs/openapi.json`.

## 9. Thanh toán VIP

Hỗ trợ MoMo, VNPAY, ZaloPay và SePay; phương thức chưa cấu hình trả `enabled: false`. Chưa được thử bằng tiền thật.

- Frontend lấy phương thức khả dụng từ `GET /api/v1/vip/payment-methods`, tạo đơn qua `POST /api/v1/vip/checkout` và chuyển người dùng tới `checkout_url` do Backend trả về.
- Backend chỉ kích hoạt VIP sau IPN có chữ ký hợp lệ, đúng mã đơn và đúng số tiền. URL Return chỉ đưa người dùng về trang kết quả; không dùng tham số trình duyệt để xác nhận đã trả tiền.
- MoMo cần `MOMO_PARTNER_CODE`, `MOMO_ACCESS_KEY`, `MOMO_SECRET_KEY`, `MOMO_API_URL`, `MOMO_REDIRECT_URL` và `MOMO_IPN_URL`.
- VNPAY cần `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, `VNPAY_PAYMENT_URL`, `VNPAY_RETURN_URL` và `VNPAY_IPN_URL`. Đăng ký URL IPN với VNPAY trong cấu hình merchant; đặt `PAYMENT_RETURN_URL` thành trang kết quả frontend.
- Dùng credentials/endpoint sandbox để kiểm thử; trước khi production, thay bằng endpoint/credentials live và dùng callback HTTPS công khai. Không commit merchant secrets; chỉ thêm vào biến môi trường của Backend.
- VNPAY là luồng checkout ngân hàng/thẻ/QR qua merchant gateway, không phải tích hợp API trực tiếp từng ngân hàng. Các phương thức chưa được cấu hình sẽ trả `enabled: false` và không cho checkout.

## 10. Kiểm thử

```bash
php artisan test
vendor/bin/pint
```

## 11. Triển khai

Dùng [Dockerfile](Dockerfile) (PHP 8.3, Apache, extension `mongodb`, cổng `10000`). Production đặt `APP_ENV=production`, `APP_DEBUG=false`, `API_DOCS_ENABLED=false` và chỉ phục vụ thư mục `public/`.

## 12. Lỗi thường gặp

Nếu response database là `disconnected`:

1. Kiểm tra `MONGODB_URI`.
2. Kiểm tra Atlas Network Access.
3. Kiểm tra Database User/password.
4. Chạy `php artisan config:clear`.
5. Kiểm tra PHP extension `mongodb`.

Nếu Cloudinary trả `403 missing permissions`:

1. Kiểm tra API Key đang Active.
2. Kiểm tra API Key có role cho phép tạo asset.
3. Kiểm tra Cloud Name, API Key và API Secret cùng một product environment.
4. Kiểm tra lại `CLOUDINARY_FOLDER`.

Nếu Gmail không gửi được:

1. Kiểm tra dùng App Password.
2. Dùng `MAIL_PORT=587` và `MAIL_SCHEME=null`.
3. Chạy `php artisan config:clear`.
4. Kiểm tra firewall/network cho SMTP.

## 13. Bảo mật bắt buộc

- Không commit `.env`.
- Không đưa MongoDB URI, MongoDB password, Cloudinary API Secret hoặc Gmail App Password vào frontend/mobile.
- Không ghi secret vào README, OpenAPI JSON hoặc log.
- Không để MongoDB Atlas `0.0.0.0/0` lâu dài.
- Không mở route test email công khai.
- Khi credential đã bị chia sẻ, rotate credential tại MongoDB Atlas, Cloudinary và Gmail.
