# Backend `resources`

Giao diện Blade của Laravel Backend: trang quản trị, trang đăng nhập và email.

```text
resources/
├── views/
│   ├── Admin/          # Trang quản trị, mỗi chức năng một thư mục
│   ├── auth/           # Trang xác thực
│   ├── layouts/        # Khung dùng chung (admin, auth, app)
│   ├── components/     # Component Blade dùng chung
│   ├── mail/, emails/  # Giao diện email
│   ├── errors/         # Trang lỗi
│   └── welcome.blade.php
├── css/, js/
└── api-docs/           # Swagger UI và openapi.json
```

## Quy tắc

- Đọc theo thứ tự: route → view → layout → partial/component.
- Chức năng quản trị mới đặt trong `views/Admin/<chức năng>/`; form dùng chung cho thêm và sửa đặt trong `form.blade.php`.
- Blade chỉ hiển thị. Truy vấn MongoDB, nghiệp vụ, xác thực và thanh toán nằm trong `app/`.
- Không đưa khóa bí mật vào view.
