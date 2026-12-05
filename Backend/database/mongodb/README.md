# Melodify MongoDB Atlas

Cách khởi tạo database nên dùng, chạy trong thư mục `Backend/`:

```bash
php artisan mongodb:initialize
```

Lệnh kiểm tra kết nối, tạo 49 collection và các index. Danh sách nằm trong [InitializeMongoDb.php](../../app/Console/Commands/InitializeMongoDb.php).

Cấu hình trong `Backend/.env`:

```env
DB_CONNECTION=mongodb
MONGODB_URI=mongodb+srv://USERNAME:PASSWORD@CLUSTER.mongodb.net/?retryWrites=true&w=majority
MONGODB_DATABASE=melodify
```

`atlas-init.js` là script cũ, được chuyển từ schema SQL ban đầu và không có đủ collection như lệnh trên. Giữ lại để tham khảo.

Lệnh không tạo dữ liệu mẫu.
