# Melodify

Melodify là hệ thống nghe nhạc trực tuyến dạng monorepo, gồm website, trang quản trị, backend API và ứng dụng mobile dùng chung một backend. Đây là đề tài môn Thực tập cơ sở (INT13147).

## Chức năng chính

- Khám phá theo chủ đề, album, nghệ sĩ; tìm kiếm.
- Phát nhạc, lời chạy theo bài, hàng chờ; trên mobile có tải bài về nghe khi mất mạng.
- Tài khoản: mật khẩu, Google, Facebook, mã gửi về điện thoại, mã QR.
- Thư viện cá nhân: yêu thích, danh sách phát, nghe gần đây, theo dõi, chia sẻ.
- Bảng xếp hạng bài hát và danh sách phát.
- Trang quản trị: quản lý nội dung, duyệt bài tải lên, người dùng, phân quyền.
- Gói VIP qua cổng thanh toán (chưa thử bằng tiền thật).

## Tổng quan kiến trúc

```text
Người dùng
   ├── Website Next.js ───────┐
   └── Mobile Expo ───────────┤
                              ▼
                     Laravel REST API
                              │
              ┌───────────────┼────────────────┐
              ▼               ▼                ▼
       MongoDB Atlas       Cloudinary       Gmail SMTP
       dữ liệu hệ thống    ảnh/media        email hệ thống
```

Frontend và mobile chỉ gọi API wrapper của Laravel. Không ứng dụng nào được kết nối trực tiếp tới MongoDB, Cloudinary hoặc Gmail.

## Các thành phần

| Thư mục | Công nghệ | Vai trò |
|---|---|---|
| `frontend/` | Next.js 16, React, TypeScript, Tailwind CSS | Website nghe nhạc |
| `Backend/` | Laravel 13, PHP 8.3 | REST API, trang quản trị, xác thực, dữ liệu, email và media |
| `Mobile/` | Expo SDK 58, React Native, Expo Router | Ứng dụng Android/iOS |

Backend sử dụng MongoDB Atlas thông qua `mongodb/laravel-mongodb`. Hình ảnh và media được lưu trên Cloudinary; MongoDB chỉ chứa URL và metadata cần thiết.

## Cấu trúc repository

```text
Melodify/
├── frontend/                 # Next.js web app
│   ├── app/                  # Pages/layouts của website
│   ├── lib/                  # API wrapper và tiện ích frontend
│   ├── public/               # Static assets
│   └── .env.example
├── Backend/                  # Laravel API
│   ├── app/Models/           # MongoDB models và relationships
│   ├── app/Services/         # Cloudinary và service dùng chung
│   ├── app/Console/          # Artisan commands
│   ├── database/mongodb/     # Script khởi tạo MongoDB Atlas
│   ├── resources/api-docs/   # OpenAPI/Swagger, không public trực tiếp
│   ├── routes/               # API và web routes
│   ├── public/               # Document root của Laravel
│   └── README.md             # Tài liệu backend chi tiết
├── Mobile/                   # Expo React Native app
│   ├── src/                  # Route (src/app), component và API wrapper
│   └── .env.example
└── README.md                 # Tài liệu tổng quan này
```

## Yêu cầu môi trường

- Git
- Node.js 22 trở lên và npm
- PHP 8.3 trở lên
- Composer 2.x
- PHP extension `mongodb`
- Tài khoản MongoDB Atlas
- Tài khoản Cloudinary
- Gmail App Password hoặc SMTP provider khác
- Development build (khuyên dùng) hoặc Expo Go nếu chạy mobile

Kiểm tra nhanh:

```bash
node --version
npm --version
php --version
composer --version
php -m | findstr mongodb
```

## Clone dự án

```bash
git clone <repository-url>
cd Melodify
```

Không commit các file `.env`, password, API secret hoặc Gmail App Password. Các file môi trường đã được đưa vào `.gitignore`.

## Cài đặt Backend

```bash
cd Backend
composer install
copy .env.example .env
php artisan key:generate
```

Mở `Backend/.env` và cấu hình:

```env
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mongodb
MONGODB_URI=mongodb+srv://<user>:<password>@<cluster>/<database>
MONGODB_DATABASE=melodify

CLOUDINARY_CLOUD_NAME=<cloud-name>
CLOUDINARY_API_KEY=<api-key>
CLOUDINARY_API_SECRET=<api-secret>

MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=<gmail>
MAIL_PASSWORD=<gmail-app-password>
MAIL_FROM_ADDRESS=<gmail>
```

Khởi tạo database và các collection/index:

```bash
php artisan mongodb:initialize
```

Chạy backend:

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Backend local: `http://127.0.0.1:8000`. Trang quản trị: `http://127.0.0.1:8000/admin`.

Tạo tài khoản quản trị đầu tiên (lệnh sẽ hỏi mật khẩu, tối thiểu 8 ký tự):

```bash
php artisan admin:create --role=super_admin
```

Tìm kiếm mặc định dùng `SEARCH_DRIVER=regex`. Nếu muốn dùng Atlas Search, chạy `php artisan search:indexes` rồi đổi cấu hình.

Chi tiết models, relationships, MongoDB, Cloudinary, email, routes và troubleshooting nằm trong [Backend/README.md](Backend/README.md).

## Cài đặt Frontend

```bash
cd frontend
npm install
copy .env.example .env.local
```

`frontend/.env.local`:

```env
NEXT_PUBLIC_API_URL=http://127.0.0.1:8000/api
```

Chạy website:

```bash
npm run dev
```

Website chạy tại `http://localhost:3000`.

Các lệnh chính:

```bash
npm run lint
npm run build
npm run start
```

## Cài đặt Mobile

```bash
cd Mobile
npm install
copy .env.example .env
```

`Mobile/.env`:

```env
EXPO_PUBLIC_API_URL=http://<LAN-IP-cua-may>:8000/api
```

Khi chạy trên điện thoại thật, không dùng `localhost`; dùng IP LAN của máy đang chạy Laravel. Điện thoại và máy tính phải cùng mạng Wi-Fi.

```bash
npm start          # development build
npm run start:go   # xem nhanh bằng Expo Go
npm run web
```

Expo Go không hỗ trợ đăng nhập Google/Facebook bằng SDK và cấu hình phát nhạc nền. Chi tiết xem [Mobile/README.md](Mobile/README.md).

## Chạy toàn bộ hệ thống

Mở ba terminal:

```bash
# Terminal 1
cd Backend
php artisan serve --host=0.0.0.0 --port=8000
```

```bash
# Terminal 2
cd frontend
npm run dev
```

```bash
# Terminal 3
cd Mobile
npx expo start
```

Kiểm tra API tại `http://127.0.0.1:8000/api/health`.

## Kiểm thử

```bash
cd Backend
php artisan test

cd ../frontend
node --experimental-strip-types --test tests/unit/*.test.mjs
npm run lint
```

## Swagger API documentation

Khi `APP_ENV=local`, Swagger luôn mở. Ở môi trường khác, bật bằng:

```env
API_DOCS_ENABLED=true
```

Sau đó mở:

```text
http://127.0.0.1:8000/api/docs
```

OpenAPI JSON nằm tại `/api/docs/openapi.json`.

Swagger/OpenAPI nằm ngoài `public/` và được Laravel phục vụ qua route. Trong production, tài liệu bị tắt mặc định để không công khai danh sách API.

## Deploy Backend lên Render

Tạo Web Service trỏ đến thư mục `Backend` hoặc cấu hình Root Directory là `Backend`.

Chọn runtime **Docker**; [Backend/Dockerfile](Backend/Dockerfile) đã cài PHP 8.3, extension `mongodb` và Apache, cổng mặc định `10000`.

Các biến bắt buộc trên Render:

```env
APP_ENV=production
APP_DEBUG=false
APP_KEY=<laravel-app-key>
API_DOCS_ENABLED=false
APP_URL=https://<backend-service>.onrender.com

DB_CONNECTION=mongodb
MONGODB_URI=<mongo-atlas-uri>
MONGODB_DATABASE=melodify

CLOUDINARY_CLOUD_NAME=<cloud-name>
CLOUDINARY_API_KEY=<api-key>
CLOUDINARY_API_SECRET=<api-secret>
```

Chỉ public thư mục `Backend/public`; không trỏ web server vào toàn bộ thư mục backend. Khi production giữ `API_DOCS_ENABLED=false`, `/api/docs` và `/api/docs/openapi.json` trả về `404`.

Nếu cần xem tài liệu tạm thời, đặt `API_DOCS_ENABLED=true` trên Render, deploy lại, truy cập `/api/docs`, sau đó đổi lại `false` và deploy lần nữa.

## Deploy Frontend

Frontend có thể deploy trên Vercel hoặc nền tảng Node.js tương đương.

Environment variable production:

```env
NEXT_PUBLIC_API_URL=https://<backend-service>.onrender.com/api
```

Build command: `npm run build`.

Start command: `npm run start`.

Backend cần cấu hình CORS để cho phép domain frontend production.

## Deploy Mobile

Trước khi build bản test hoặc production, cập nhật:

```env
EXPO_PUBLIC_API_URL=https://<backend-service>.onrender.com/api
```

Các lệnh thường dùng:

```bash
npx expo start
npx expo run:android
npx expo run:ios
```

## Luồng dữ liệu chính

1. Người dùng thao tác trên website hoặc mobile.
2. API wrapper gửi request đến Laravel API.
3. Laravel xác thực request và xử lý nghiệp vụ.
4. MongoDB Atlas lưu user, bài hát, album, playlist, lịch sử và dữ liệu liên quan.
5. Cloudinary lưu ảnh/media; backend trả URL cho client.
6. Gmail SMTP gửi email xác thực, thông báo hoặc khôi phục tài khoản.

## Bảo mật

- Không đưa MongoDB URI, Cloudinary API Secret hoặc Gmail App Password vào frontend/mobile.
- Không commit `.env` lên Git.
- Production phải dùng `APP_DEBUG=false`.
- Swagger production mặc định tắt bằng `API_DOCS_ENABLED=false`.
- Chỉ public thư mục `Backend/public`.
- Khi credential từng bị chia sẻ, hãy tạo credential mới và thu hồi credential cũ.
- CORS production chỉ nên cho phép các domain thực tế của frontend/mobile.

## Troubleshooting nhanh

### MongoDB không kết nối

- Kiểm tra `MONGODB_URI` và `MONGODB_DATABASE`.
- Kiểm tra IP access list trên MongoDB Atlas.
- Kiểm tra username/password và quyền database user.
- Kiểm tra PHP extension `mongodb` đã bật.

### Mobile không gọi được API

- Không dùng `localhost` trên điện thoại thật.
- Dùng IP LAN của máy chạy backend.
- Kiểm tra firewall và hai thiết bị cùng mạng.
- Kiểm tra `EXPO_PUBLIC_API_URL` có hậu tố `/api`.

### Swagger không mở

- Local: đặt `API_DOCS_ENABLED=true`.
- Production: Swagger bị khóa có chủ đích khi đặt `false`.
- Sau khi đổi `.env`, chạy `php artisan config:clear` và khởi động lại backend.

### Cloudinary upload thất bại

- Kiểm tra Cloud Name, API Key và API Secret cùng một Cloudinary environment.
- Kiểm tra API key còn Active và có quyền upload.
- Không đặt Cloudinary API Secret ở frontend/mobile.

## Tài liệu liên quan

- [Backend README](Backend/README.md): tài liệu đầy đủ về Laravel API, models, relationships, database, Cloudinary, email và deploy backend.
- [Frontend README](frontend/README.md): cài đặt và quy ước của website.
- [Mobile README](Mobile/README.md): cài đặt, đăng nhập SDK và quy ước của ứng dụng mobile.
- [Hướng dẫn Expo](Mobile/README_MOBILE_GUIDE.md): kết nối điện thoại và lỗi thường gặp.
