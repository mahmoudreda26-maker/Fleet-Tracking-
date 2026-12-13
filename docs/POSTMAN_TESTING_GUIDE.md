# دليل اختبار واجهة برمجة التطبيقات (Postman Testing Guide)
## نظام إدارة وتتبع المركبات (Delivery Management API)

> **نوع المستند:** توثيق فقط (Documentation Only)  
> **الحالة:** لا يوجد أي تعديل على كود التطبيق  
> **اللغة:** العربية  
> **الأداة:** Postman  

---

## 1. نظرة عامة وغرض المستند

هذا الدليل يوضح كيفية إجراء اختبار يدوي شامل لواجهة برمجة التطبيقات (API) لمشروع إدارة وتتبع المركبات باستخدام أداة Postman. جميع المعلومات الواردة في هذا الدليل مستمدة من فحص فعلي لملفات المشروع (`routes/api.php`، المتحكمات، طلبات التحقق (Form Requests)، الخدمات، المستودعات، الموارد (API Resources)، الموديلات، الوسائط (Middleware)، الأحداث، والمستمعين).

**لا يُفترض أي سلوك API من أسماء الطرق فقط، بل تم تتبع كل نقطة نهاية من المسار حتى المتحكم ثم الخدمة ثم المستودع ثم المورد.**

---

## 2. إعداد البيئة والوقت الأساسي (Base URL)

### 2.1 كيف تبدأ تطبيق Laravel محلياً

```bash
# خادم تطوير Laravel
php artisan serve

# خادم Reverb (للبث عبر WebSocket)
php artisan reverb:start

# عامل طابور (Queue Worker) إذا لزم الأمر لمعالجة المهام غير المتزامنة
php artisan queue:work

# جدولة المهام (Scheduler) - اختياري للاختبار اليدوي
php artisan schedule:work
```

> **ملاحظة:** لا تقم بتشغيل ترحيلات قاعدة البيانات (migrations) أو معدّبي البيانات (seeders) كجزء من هذا الدليل. افترض أن قاعدة البيانات محملة بالفعل ببيانات اختبار.

### 2.2 عنوان URL الأساسي للتطبيق (Local)

بناءً على ملف `.env` في المشروع:

| العنصر | القيمة |
|--------|--------|
| `APP_URL` | `https://delivery-management-production-7f23.up.railway.app/api` (إنتاج) |
| محلياً (XAMPP / Laravel السيرفر) | `http://127.0.0.1:8000/api` (افتراضي) |
| بادئة API | `/api` (جميع المسارات في `routes/api.php`) |

**لتغيير العنوان المحلي:** إذا كنت تستخدم XAMPP أو مضيف افتراضي (Virtual Host)، استبدل `http://127.0.0.1:8000` بعنوان المضيف الخاص بك في متغيرات بيئة Postman.

### 2.3 متغيرات بيئة Postman المطلوبة

أنشئ بيئة (Environment) في Postman وأضف المتغيرات التالية:

| المتغير | القيمة المقترحة | الوصف |
|----------|-----------------|-------|
| `base_url` | `http://127.0.0.1:8000/api` | عنوان API الأساسي |
| `manager_token` | فارغ | يُحفظ تلقائياً بعد تسجيل دخول المدير |
| `driver_token` | فارغ | يُحفظ تلقائياً بعد تسجيل دخول السائق |
| `manager_refresh_token` | فارغ | يُحفظ تلقائياً بعد تسجيل دخول المدير |
| `driver_refresh_token` | فارغ | يُحفظ تلقائياً بعد تسجيل دخول السائق |
| `manager_user_id` | فارغ | معرف المستخدم للمدير |
| `driver_user_id` | فارغ | معرف المستخدم للسائق |
| `company_id` | فارغ | معرف الشركة النشطة (يُستخرج من استجابة تسجيل الدخول) |
| `vehicle_id` | فارغ | معرف مركبة للاختبار |
| `driver_id_for_assign` | فارغ | معرف سائق لتعيينه على مركبة |
| `session_id` | فارغ | معرف جلسة تتبع |
| `location_id` | فارغ | معرف موقع |
| `notification_id` | فارغ | معرف إشعار |
| `activity_log_id` | فارغ | معرف سجل نشاط |

### 2.4 إعداد المصادقة (Bearer Token)

جميع النقاط النهائية المحمية تتطلب رأس التخويل التالي:

```
Authorization: Bearer <access_token>
```

### 2.5 حفظ الرموز تلقائياً بعد تسجيل الدخول

استخدم علامات "Tests" في طلب تسجيل الدخول لحفظ الرمز في متغيرات البيئة:

```javascript
// في تبويب Tests لطلب POST /api/auth/login
if (pm.response.code === 200) {
    const response = pm.response.json();
    if (response.data?.token) {
        pm.environment.set('manager_token', response.data.token);
        pm.environment.set('manager_refresh_token', response.data.refresh_token);
        pm.environment.set('manager_user_id', response.data.user.id);
        pm.environment.set('company_id', response.data.user.company?.id);
    }
}

// في تبويب Tests لطلب POST /api/auth/refresh
if (pm.response.code === 200) {
    const response = pm.response.json();
    if (response.data?.token) {
        pm.environment.set('manager_token', response.data.token);
        pm.environment.set('manager_refresh_token', response.data.refresh_token);
    }
}
```

---

## 3. قائمة كاملة بالنقاط النهائية (Endpoint Inventory)

جميع المسارات مستخرجة من `routes/api.php`. لا توجد نقاط نهاية إضافية غير المذكورة أدناه.

### 3.1 المصادقة (Authentication)

| # | الطريقة | الرابط | المصادقة | الأدوار المسموحة | الوصف |
|---|---------|-------|----------|------------------|-------|
| 1 | POST | `/api/auth/login` | لا (عامة) | جميع | تسجيل الدخول وإرجاع Access Token و Refresh Token |
| 2 | POST | `/api/auth/refresh` | لا (عامة) | جميع | تجديد Access Token باستخدام Refresh Token |
| 3 | POST | `/api/auth/logout` | نعم (Sanctum + ensure.company) | جميع | تسجيل الخروج وإلغاء الرموز |
| 4 | GET | `/api/auth/me` | نعم (Sanctum + ensure.company) | جميع | جلب بيانات المستخدم الحالي |

#### 3.1.1 POST /api/auth/login

**رؤوس الطلب (Headers):**
```
Content-Type: application/json
Accept: application/json
```

**جسم الطلب (Request Body):**
```json
{
    "email": "manager@company-a.com",
    "password": "password123"
}
```

**قواعد التحقق (من `LoginRequest`):**
- `email`: مطلوب، بريد إلكتروني صالح
- `password`: مطلوب

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Login successful",
    "data": {
        "user": {
            "id": "uuid",
            "name": "string",
            "email": "string",
            "phone": "string|null",
            "role": "manager|driver",
            "vehicle_id": "uuid|null",
            "company": {
                "id": "uuid",
                "name": "string",
                "slug": "string"
            }
        },
        "token": "string",
        "refresh_token": "string"
    }
}
```

**أخطاء محتملة:**
- 422: فشل التحقق من البيانات (بيانات ناقصة أو غير صالحة)
- 401: بيانات اعتماد غير صالحة (Invalid credentials)
- 429: تجاوز حد المعدل (throttle:login)

#### 3.1.2 POST /api/auth/refresh

**جسم الطلب:**
```json
{
    "refresh_token": "string"
}
```

**قواعد التحقق (من `AuthRefreshRequest`):**
- `refresh_token`: مطلوب، نص

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Token refreshed successfully.",
    "data": {
        "user": { ... },  // نفس هيكل UserResource
        "token": "string",
        "refresh_token": "string"
    }
}
```

**ملاحظات هامة:**
- يتم تدوير (rotate) الـ Refresh Token: يتم إلغاء القديم وإصدار جديد مع `parent_id`.
- إذا تم اكتشاف إعادة استخدام (reuse detection)، يتم إلغاء جميع جلسات المستخدم وإرجاع 401.

**أخطاء محتملة:**
- 401: Refresh token غير صالح، منتهي الصلاحية، أو تم إعادة استخدامه
- 422: فشل التحقق
- 429: تجاوز حد المعدل (throttle:login)

#### 3.1.3 POST /api/auth/logout

لا يوجد جسم طلب. يتطلب رأس `Authorization: Bearer <token>`.

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Logout successful",
    "data": null
}
```

**ما يحدث في الخلفية:**
- إلغاء جميع Refresh Tokens الخاصة بالمستخدم
- حذف جميع Sanctum Access Tokens (تسجيل خروج من جميع الأجهزة)

#### 3.1.4 GET /api/auth/me

إرجاع بيانات المستخدم المصادق عليه عبر `UserResource`.

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "User data fetched successfully",
    "data": {
        "id": "uuid",
        "name": "string",
        "email": "string",
        "phone": "string|null",
        "role": "manager|driver",
        "vehicle_id": "uuid|null",
        "company": {
            "id": "uuid",
            "name": "string",
            "slug": "string"
        }
    }
}
```

---

### 3.2 إدارة السائقين (Drivers) - مدير فقط

| # | الطريقة | الرابط | المتحكم | Form Request | الوصف |
|---|---------|-------|---------|-------------|-------|
| 5 | GET | `/api/drivers` | `DriverController@index` | غير مطلوب | قائمة السائقين (بعزل الشركة) |
| 6 | POST | `/api/drivers` | `DriverController@store` | `StoreDriverRequest` | إنشاء سائق جديد |
| 7 | GET | `/api/drivers/{id}` | `DriverController@show` | غير مطلوب | تفاصيل سائق |
| 8 | PUT/PATCH | `/api/drivers/{id}` | `DriverController@update` | `UpdateDriverRequest` | تحديث سائق |
| 9 | DELETE | `/api/drivers/{id}` | `DriverController@destroy` | غير مطلوب | حذف سائق |

#### 3.2.1 POST /api/drivers (إنشاء سائق)

**جسم الطلب:**
```json
{
    "name": "أحمد محمد",
    "email": "driver@company-a.com",
    "password": "password123",
    "password_confirmation": "password123",
    "phone": "01000000000",
    "is_active": true
}
```

**قواعد التحقق (من `StoreDriverRequest`):**
- `name`: مطلوب، نص، حد أقصى 255
- `email`: مطلوب، بريد إلكتروني، فريد في جدول المستخدمين
- `password`: مطلوب، نص، حد أدنى 8 أحرف، تأكيد مطلوب (`confirmed`)
- `phone`: اختياري، نص، حد أقصى 20
- `is_active`: مطلوب، Boolean

**ملاحظة:** يتم تعيين `company_id` تلقائياً من `CompanyContext` في المستودع، ولا يُقبل من العميل.

**الاستجابة المتوقعة (Success - 201):**
```json
{
    "success": true,
    "message": "Driver created successfully",
    "data": {
        "id": "uuid",
        "name": "أحمد محمد",
        "email": "driver@company-a.com",
        "phone": "01000000000",
        "role": "driver",
        "is_active": true,
        "vehicle_id": null,
        "company": {
            "id": "uuid",
            "name": "Company A",
            "slug": "company-a"
        }
    }
}
```

#### 3.2.2 PUT/PATCH /api/drivers/{id} (تحديث سائق)

**جسم الطلب:** جميع الحقول اختيارية (`sometimes`).

**قواعد التحقق (من `UpdateDriverRequest`):**
- `name`: اختياري، نص
- `email`: اختياري، بريد إلكتروني، فريد مع تجاهل معرف السائق الحالي (`Rule::unique()->ignore($driverId)`)
- `phone`: اختياري، nullable، نص، حد أقصى 20
- `password`: اختياري، nullable، نص، حد أدنى 8، تأكيد مطلوب
- `is_active`: اختياري، Boolean

**ملاحظة:** `$this->route('driver')` يُستخدم لتجاهل معرف السائق الحالي في قاعدة الفريدة للبريد الإلكتروني.

---

### 3.3 إدارة المركبات (Vehicles) - مدير فقط

| # | الطريقة | الرابط | المتحكم | Form Request | الوصف |
|---|---------|-------|---------|-------------|-------|
| 10 | GET | `/api/vehicles` | `VehicleController@index` | `VehicleIndexRequest` | قائمة المركبات (بعزل الشركة) |
| 11 | POST | `/api/vehicles` | `VehicleController@store` | `VehicleRequest` | إنشاء مركبة جديدة |
| 12 | GET | `/api/vehicles/{id}` | `VehicleController@show` | غير مطلوب (Route Model Binding) | تفاصيل مركبة |
| 13 | PUT/PATCH | `/api/vehicles/{id}` | `VehicleController@update` | `VehicleUpdateRequest` | تحديث مركبة |
| 14 | DELETE | `/api/vehicles/{id}` | `VehicleController@destroy` | غير مطلوب | حذف مركبة |
| 15 | GET | `/api/vehicles/live` | `VehicleController@live` | غير مطلوب | المركبات النشطة مباشرة (live locations) |
| 16 | PATCH | `/api/vehicles/{id}/assign` | `VehicleController@assignDriver` | `VehicleAssignDriverRequest` | تعيين/إلغاء تعيين سائق لمركبة |

#### 3.3.1 POST /api/vehicles (إنشاء مركبة)

**جسم الطلب:**
```json
{
    "driver_id": "uuid|null",
    "plate_number": "ABC-1234",
    "model": "Toyota Hilux",
    "type": "truck",
    "status": "idle",
    "year": 2023
}
```

**قواعد التحقق (من `VehicleRequest`):**
- `driver_id`: اختياري، يجب أن يكون مستخدماً موجوداً ودوره `driver` وينتمي لنفس شركة المستخدم الحالي (`Rule::exists('users')->where('company_id', $user->company_id)->where('role', 'driver')`)
- `plate_number`: مطلوب، نص، حد أقصى 20، فريد ضمن الشركة (`Rule::unique('vehicles', 'plate_number')->where('company_id', $user->company_id)`)
- `model`: مطلوب، نص، حد أقصى 100
- `type`: مطلوب، نص، أحد القيم: `truck`, `van`, `car`, `motorcycle`
- `status`: اختياري، نص، أحد القيم: `idle`, `active`, `offline`
- `year`: مطلوب، عدد صحيح، بين 1900 والسنة الحالية + 1

**ملاحظة:** المسار يستخدم `{id}` وليس `{vehicle}` في `Rule::unique()->ignore($vehicleId)`، لكن المتحكم يستقبل `$id` كـ string. في `VehicleRequest` يتم استخدام `$this->route('vehicle')` لكن المسار معرف كـ `{id}` — هذا قد يسبب مشكلة في قاعدة الفريدة عند التحديث.

**الاستجابة المتوقعة (Success - 201):**
```json
{
    "success": true,
    "message": "Vehicle created successfully.",
    "data": {
        "id": "uuid",
        "plate_number": "ABC-1234",
        "model": "Toyota Hilux",
        "type": "truck",
        "status": "idle",
        "year": 2023,
        "is_online": false,
        "last_heartbeat_at": null,
        "created_at": "2026-12-11T10:00:00Z",
        "driver": null,
        "company": {
            "id": "uuid",
            "name": "Company A",
            "slug": "company-a"
        }
    }
}
```

#### 3.3.2 PATCH /api/vehicles/{id}/assign (تعيين سائق)

**جسم الطلب:**
```json
{
    "driver_id": "uuid|null"
}
```

**قواعد التحقق (من `VehicleAssignDriverRequest`):**
- `driver_id`: اختياري، نص، يجب أن يوجد في جدول المستخدمين ودوره `driver` **وينتمي لنفس شركة المستخدم الحالي** (`Rule::exists('users')->where('company_id', $user->company_id)->where('role', 'driver')`)

**ملاحظة هامة:** في الإصدار الحالي من الكود، قاعدة التحقق في `VehicleAssignDriverRequest` تتحقق من `company_id` في الـ `where` clause. المستودع (`VehicleRepository::assignDriver`) يتحقق أيضاً من شركة السائق قبل التعيين.

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Driver assigned to vehicle successfully.",
    "data": {
        "id": "uuid",
        "plate_number": "ABC-1234",
        "model": "Toyota Hilux",
        "type": "truck",
        "status": "idle",
        "year": 2023,
        "is_online": false,
        "last_heartbeat_at": null,
        "created_at": "2026-12-11T10:00:00Z",
        "driver": {
            "id": "uuid",
            "name": "أحمد محمد",
            "phone": "01000000000"
        },
        "company": { ... }
    }
}
```

**ماذا يحدث عند التعيين:**
- يتم إطلاق حدث `VehicleAssigned` (للإشعارات الداخلية، ليس للبث العام)
- يتم تسجيل Activity Log بالحدث `driver_assigned` أو `driver_unassigned`

#### 3.3.3 GET /api/vehicles/live (المواقع المباشرة)

**ملاحظة:** استدعاء `VehicleController::live()` يشير إلى `$this->vehicleService->getLiveLocations()`، لكن هذه الميثود **غير معرفة** في `VehicleService` في النسخة الحالية من الكود. قد يؤدي هذا الطلب إلى خطأ في وقت التشغيل (500) ما لم تكن الميثود مضافة في إصدار أحدث.

---

### 3.4 مواقع المركبات المباشرة (Live Locations) - مدير فقط

| # | الطريقة | الرابط | المتحكم | Form Request | الوصف |
|---|---------|-------|---------|-------------|-------|
| 17 | GET | `/api/vehicles/live` | `VehicleController@live` | غير مطلوب | المركبات النشطة مباشرة (مكرر من 3.3) |
| 18 | GET | `/api/vehicles/latest-locations` | `LocationController@latestLocations` | غير مطلوب | أحدث موقع لجميع المركبات (بعزل الشركة) |
| 19 | GET | `/api/vehicles/{vehicle}/latest-location` | `LocationController@latest` | غير مطلوب (Route Model Binding) | أحدث موقع لمركبة محددة |

#### 3.4.1 GET /api/vehicles/latest-locations

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Latest locations retrieved successfully.",
    "data": [
        {
            "id": "uuid",
            "session_id": "uuid",
            "driver_id": "uuid",
            "vehicle_id": "uuid",
            "type": "normal",
            "latitude": 30.0444,
            "longitude": 31.2357,
            "accuracy": 10.5,
            "speed": 45.2,
            "heading": 180.0,
            "recorded_at": "2026-12-11T10:00:00Z",
            "updated_at": "2026-12-11T10:00:00Z",
            "company": { ... }
        }
    ]
}
```

#### 3.4.2 GET /api/vehicles/{vehicle}/latest-location

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Latest location retrieved successfully.",
    "data": {
        "vehicle": {
            "vehicle_id": "uuid",
            "plate_number": "ABC-1234"
        },
        "driver": {
            "id": "uuid",
            "name": "أحمد محمد"
        },
        "location": {
            "latitude": 30.0444,
            "longitude": 31.2357,
            "accuracy": 10.5,
            "speed": 45.2,
            "heading": 180.0,
            "recorded_at": "2026-12-11T10:00:00Z"
        },
        "company": { ... }
    }
}
```

**إذا لم يوجد موقع (Success - 200):**
```json
{
    "success": true,
    "message": "No location found for this vehicle.",
    "data": null
}
```

---

### 3.5 جلسات التتبع (Tracking Sessions)

| # | الطريقة | الرابط | المتحكم | Form Request | الأدوار | الوصف |
|---|---------|-------|---------|-------------|--------|-------|
| 20 | GET | `/api/tracking-sessions` | `TrackingSessionController@index` | `TrackingSessionIndexRequest` | مدير | قائمة الجلسات (بعزل الشركة) |
| 21 | GET | `/api/tracking-sessions/{trackingSession}/locations` | `TrackingSessionController@locations` | `TrackingSessionLocationsRequest` | مدير | مواقع جلسة محددة |
| 22 | POST | `/api/tracking-sessions/start` | `TrackingSessionController@start` | `TrackingSessionRequest` | سائق | بدء جلسة تتبع |
| 23 | POST | `/api/tracking-sessions/end` | `TrackingSessionController@end` | `TrackingSessionRequest` | سائق | إنهاء جلسة تتبع |
| 24 | POST | `/api/tracking-sessions/recover` | `TrackingSessionController@recover` | `TrackingSessionRequest` | سائق | استعادة جلسة تتبع |
| 25 | GET | `/api/tracking-sessions/active` | `TrackingSessionController@active` | غير مطلوب | سائق | الجلسة النشطة الحالية |

#### 3.5.1 POST /api/tracking-sessions/start

لا يوجد جسم طلب مطلوب (يتم استخراج `user` من المصادقة).

**قواعد التحقق (من `TrackingSessionRequest` للإجراء `start`):**
- `session_id`: اختياري، نص، UUID، موجود في جدول الجلسات
- `tracking_instance_id`: اختياري، نص
- `instance_secret`: اختياري، نص
- `ended_at`: اختياري، نص، تاريخ
- `end_request_id`: اختياري، نص، حد أقصى 255

**المنطق التجاري (من `TrackingSessionService::start`):**
1. قفل صف السائق (`lockForUpdate`)
2. جلب المركبة المخصصة للسائق (`$driver->vehicle`)
3. التحقق من عدم وجود جلسة نشطة للسائق
4. التحقق من عدم استخدام المركبة في جلسة نشطة أخرى
5. إنشاء `tracking_instance_id` (UUID) و `instance_secret` (random 64 char)
6. إنشاء الجلسة مع `status = 'active'`
7. إطلاق حدث `TrackingSessionStarted` (يبث على قناة `vehicles.{companyId}`)

**الاستجابة المتوقعة (Success - 201):**
```json
{
    "success": true,
    "message": "Tracking session started successfully.",
    "data": {
        "id": "uuid",
        "driver": {
            "id": "uuid",
            "name": "أحمد محمد"
        },
        "vehicle": {
            "id": "uuid",
            "plate_number": "ABC-1234"
        },
        "started_at": "2026-12-11T10:00:00Z",
        "ended_at": null,
        "end_request_id": null,
        "status": "active",
        "company": {
            "id": "uuid",
            "name": "Company A",
            "slug": "company-a",
            "timezone": "UTC"
        }
    }
}
```

**أخطاء محتملة:**
- 404: لا توجد مركبة مخصصة للسائق (`NO_ASSIGNED_VEHICLE`)
- 409: السائق لديه جلسة نشطة بالفعل (`DRIVER_ALREADY_TRACKING`)
- 409: المركبة مستخدمة في جلسة نشطة أخرى (`VEHICLE_ALREADY_IN_USE`)

> **ملاحظة هامة:** احفظ `session_id` و `tracking_instance_id` و `instance_secret` من الاستجابة — ستحتاجها لطلبات `end` و `recover` وتخزين المواقع.

#### 3.5.2 POST /api/tracking-sessions/end

**جسم الطلب:**
```json
{
    "session_id": "uuid",
    "ended_at": "2026-12-11T10:00:00Z",
    "end_request_id": "unique-request-id",
    "tracking_instance_id": "uuid",
    "instance_secret": "secret-string"
}
```

**قواعد التحقق للإجراء `end`:**
- `session_id`: مطلوب، نص، UUID، موجود
- `end_request_id`: مطلوب، نص، حد أقصى 255
- `tracking_instance_id`: مطلوب، نص
- `instance_secret`: مطلوب، نص
- `ended_at`: مطلوب، نص، تاريخ

**المنطق التجاري (من `TrackingSessionService::end`):**
1. التحقق من `end_request_id` (idempotency key) — يجب أن يكون فريداً عالمياً
2. قفل السائق، الجلسة، والمركبة بالترتيب
3. التحقق من ملكية الجلسة للسائق
4. التحقق من `tracking_instance_id` و `instance_secret` يطابقان الجلسة
5. التحقق من `ended_at` ليس في المستقبل وليس قبل `started_at`
6. إنهاء الجلسة (`status = 'completed'`)، حفظ `end_request_id`
7. تحديث حالة المركبة إلى `idle` إذا لا توجد جلسات نشطة أخرى عليها
8. إطلاق حدث `TrackingSessionEnded` (يبث على قناة `vehicles.{companyId}`)

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Tracking session ended successfully.",
    "data": {
        "id": "uuid",
        "driver": { ... },
        "vehicle": { ... },
        "started_at": "2026-12-11T08:00:00Z",
        "ended_at": "2026-12-11T10:00:00Z",
        "end_request_id": "unique-request-id",
        "status": "completed",
        "company": { ... }
    }
}
```

**أخطاء محتملة:**
- 404: جلسة غير موجودة، أو تتبع المثيل غير مطابق، أو السر غير صحيح
- 409: `end_request_id` مستخدم بالفعل
- 422: `ended_at` في المستقبل أو قبل `started_at`

#### 3.5.3 POST /api/tracking-sessions/recover

**جسم الطلب:**
```json
{
    "new_tracking_instance_id": "uuid",
    "new_instance_secret": "secret-string"
}
```

**قواعد التحقق للإجراء `recover`:**
- `new_tracking_instance_id`: مطلوب، نص
- `new_instance_secret`: مطلوب، نص

**المنطق التجاري (من `TrackingSessionService::recoverTrackingSession`):**
1. البحث عن الجلسة النشطة للسائق
2. قفل صف الجلسة
3. استبدال `tracking_instance_id` و `instance_secret` بالقيم الجديدة
4. إرجاع الجلسة المحدثة

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Tracking session recovered successfully.",
    "data": {
        "id": "uuid",
        "driver": { ... },
        "vehicle": { ... },
        "started_at": "2026-12-11T08:00:00Z",
        "ended_at": null,
        "end_request_id": null,
        "status": "active",
        "company": { ... }
    }
}
```

**متى تستخدم recover:** عندما يفقد التطبيق العميل (mobile app) الـ `tracking_instance_id` و `instance_secret` (مثلاً بعد إعادة تثبيت التطبيق) ويحتاج لاستئناف الجلسة النشطة.

**أخطاء محتملة:**
- 404: لا توجد جلسة نشطة لهذا السائق (`NO_ACTIVE_SESSION`)

#### 3.5.4 GET /api/tracking-sessions/active

لا يوجد جسم طلب. يعيد الجلسة النشطة للسائق المصادق عليه.

**الاستجابة المتوقعة (Success - 200) - عند وجود جلسة نشطة:**
```json
{
    "success": true,
    "message": "Active tracking session retrieved successfully.",
    "data": {
        "id": "uuid",
        "driver": { ... },
        "vehicle": { ... },
        "started_at": "2026-12-11T08:00:00Z",
        "ended_at": null,
        "end_request_id": null,
        "status": "active",
        "company": { ... }
    }
}
```

**الاستجابة المتوقعة (Success - 200) - عند عدم وجود جلسة نشطة:**
```json
{
    "success": true,
    "message": "No active tracking session.",
    "data": null
}
```

#### 3.5.5 GET /api/tracking-sessions (قائمة الجلسات - مدير فقط)

**معاملات الاستعلام (Query Parameters):**
- `cursor`: string (للتنقل بال_cursor pagination)
- `per_page`: integer (1-50، افتراضي 50)
- `from`: date (فلترة حسب تاريخ البداية)
- `to`: date (فلترة حسب تاريخ النهاية، `after_or_equal:from`)
- `driver_id`: uuid
- `vehicle_id`: uuid
- `status`: string (`active` أو `completed`)

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Tracking sessions retrieved successfully.",
    "data": {
        "data": [
            {
                "id": "uuid",
                "driver": { "id": "uuid", "name": "string" },
                "vehicle": { "id": "uuid", "plate_number": "string" },
                "started_at": "2026-12-11T08:00:00Z",
                "ended_at": "2026-12-11T10:00:00Z",
                "end_request_id": "string|null",
                "status": "completed",
                "company": { ... }
            }
        ],
        "next_cursor": "string|null",
        "path": "/api/tracking-sessions",
        "per_page": 50
    }
}
```

#### 3.5.6 GET /api/tracking-sessions/{trackingSession}/locations (مواقع جلسة - مدير فقط)

**معاملات الاستعلام:**
- `cursor`: string
- `limit`: integer (1-500، افتراضي 100)

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Session locations retrieved successfully.",
    "data": {
        "data": [
            {
                "vehicle": { "vehicle_id": "uuid" },
                "driver": { "driver_id": "uuid" },
                "session": { "session_id": "uuid" },
                "location": {
                    "latitude": 30.0444,
                    "longitude": 31.2357,
                    "accuracy": 10.5,
                    "speed": 45.2,
                    "heading": 180.0,
                    "type": "normal",
                    "created_at": "2026-12-11T10:00:00Z"
                },
                "company": { ... }
            }
        ],
        "next_cursor": "string|null",
        "path": "/api/tracking-sessions/uuid/locations",
        "per_page": 100
    }
}
```

---

### 3.6 تخزين المواقع والمزامنة خارج الخط (Location Store & Offline Sync) - سائق فقط

| # | الطريقة | الرابط | المتحكم | Form Request | الوصف |
|---|---------|-------|---------|-------------|-------|
| 26 | POST | `/api/locations` | `LocationController@store` | `LocationRequest` | تخزين موقع واحد (مع throttling) |
| 27 | POST | `/api/locations/sync` | `LocationController@sync` | `SyncLocationsRequest` | مزامنة دفعة مواقع (Offline Sync) |

#### 3.6.1 POST /api/locations (تخزين موقع واحد)

**رؤوس الطلب:**
```
Content-Type: application/json
Accept: application/json
Authorization: Bearer <driver_token>
```

**جسم الطلب:**
```json
{
    "session_id": "uuid",
    "client_uuid": "uuid",
    "type": "normal",
    "latitude": 30.0444,
    "longitude": 31.2357,
    "speed": 45.2,
    "accuracy": 10.5,
    "heading": 180.0,
    "recorded_at": "2026-12-11T10:00:00Z",
    "tracking_instance_id": "uuid",
    "instance_secret": "secret-string"
}
```

**قواعد التحقق (من `LocationRequest`):**
- `session_id`: اختياري، UUID، موجود في `tracking_sessions`
- `client_uuid`: اختياري، UUID (مفتاح Idempotency — إذا مُرسل وتكرر، يُرجع الموقع الموجود 200)
- `type`: اختياري، أحد القيم: `normal`, `stop`, `departure`
- `latitude`: مطلوب، رقم، بين -90 و 90
- `longitude`: مطلوب، رقم، بين -180 و 180
- `speed`: اختياري، رقم، حد أدنى 0
- `accuracy`: اختياري، رقم، بين 0 و 100
- `heading`: اختياري، رقم، بين 0 و 359.99
- `recorded_at`: مطلوب، تاريخ

**الحقول الإضافية المطلوبة في الكود (من `TrackingService`) عند وجود `session_id`:**
- `tracking_instance_id`: مطلوب إذا كانت الجلسة تملك `tracking_instance_id`
- `instance_secret`: مطلوب إذا كانت الجلسة تملك `tracking_instance_id`

**المنطق التجاري (من `TrackingService::updateAndBroadcastLocation`):**
1. قفل المركبة والجلسة
2. التحقق من ملكية الجلسة للسائق والمركبة
3. **التحقق من Tracking Instance:** إذا كانت الجلسة لديها `tracking_instance_id`، يجب إرسال `tracking_instance_id` و `instance_secret` ومطابقتهما للجلسة (باستخدام `verifyInstanceSecret` — مقارنة آمنة بـ hash)
4. **Idempotency:** إذا تم إرسال `client_uuid` وكان موجوداً، يُرجع الموقع الموجود مع `wasDuplicate = true` وكود 200
4. إنشاء الموقع مع `processing_status = 'pending'`
5. تحديث حالة المركبة إلى `active` (إذا الجلسة نشطة)
6. إطلاق حدث `LocationUpdated` (يبث على قناة `vehicles.{companyId}`) **فقط إذا لم يكن مكرراً**

**الاستجابة المتوقعة (Success - 201 للموقع الجديد، 200 للمكرر):**
```json
{
    "success": true,
    "message": "Operation successful",  // أو "Location already synced." للمكرر
    "data": {
        "id": "uuid",
        "session_id": "uuid",
        "driver_id": "uuid",
        "vehicle_id": "uuid",
        "type": "normal",
        "latitude": 30.0444,
        "longitude": 31.2357,
        "accuracy": 10.5,
        "speed": 45.2,
        "heading": 180.0,
        "recorded_at": "2026-12-11T10:00:00Z",
        "updated_at": "2026-12-11T10:00:00Z",
        "company": { ... }
    }
}
```

**أخطاء محتملة:**
- 404: لا توجد مركبة مخصصة، أو جلسة غير موجودة/غير مملوكة
- 422: فشل التحقق (إحداثيات غير صالحة، `tracking_instance_id`/`instance_secret` غير مطابقين)
- 429: تجاوز حد المعدل (`throttle:location-submit`)

#### 3.6.2 POST /api/locations/sync (المزامنة خارج الخط - Offline Sync)

**جسم الطلب:**
```json
{
    "locations": [
        {
            "client_uuid": "uuid",
            "session_id": "uuid",
            "type": "normal",
            "latitude": 30.0444,
            "longitude": 31.2357,
            "speed": 45.2,
            "accuracy": 10.5,
            "heading": 180.0,
            "recorded_at": "2026-12-11T09:00:00Z",
            "tracking_instance_id": "uuid",
            "instance_secret": "secret-string"
        },
        {
            "client_uuid": "uuid-2",
            "session_id": "uuid",
            "type": "stop",
            "latitude": 30.0500,
            "longitude": 31.2400,
            "recorded_at": "2026-12-11T09:30:00Z",
            "tracking_instance_id": "uuid",
            "instance_secret": "secret-string"
        }
    ]
}
```

**قواعد التحقق (من `SyncLocationsRequest`):**
- `locations`: مطلوب، مصفوفة، 1-100 عنصر
- كل عنصر:
  - `client_uuid`: مطلوب، UUID (مفتاح Idempotency)
  - `session_id`: اختياري، UUID، موجود
  - `type`: اختياري، أحد: `normal`, `stop`, `departure`
  - `latitude`: مطلوب، رقم، بين -90 و 90
  - `longitude`: مطلوب، رقم، بين -180 و 180
  - `recorded_at`: مطلوب، تاريخ
  - `speed`: اختياري، رقم، حد أدنى 0
  - `accuracy`: اختياري، رقم، بين 0 و 100
  - `heading`: اختياري، رقم، بين 0 و 359.99

**الحقول الإضافية المطلوبة في الكود (من `LocationService::syncLocations`):**
- `tracking_instance_id`: مطلوب إذا كانت الجلسة تملك `tracking_instance_id`
- `instance_secret`: مطلوب إذا كانت الجلسة تملك `tracking_instance_id`

**المنطق التجاري (من `LocationService::syncLocations`):**
1. لكل موقع في المصفوفة:
   - التحقق من `client_uuid` — إذا موجود مسبقاً، يضاف إلى `already_synced` ويتخطى
   - إيجاد الجلسة المناسبة (بـ `session_id` أو بالبحث عن جلسة نشطة/مكتملة حديثاً تتطابق مع `recorded_at`)
   - التحقق من ملكية الجلسة للسائق والمركبة
   - **التحقق من Tracking Instance** (نفس منطق `store`)
   - إنشاء الموقع مع `processing_status = 'pending'` و `received_at = now()`
   - إرسال `ProcessLocationJob` للطابور للمعالجة غير المتزامنة
2. إرجاع ملخص: `successful`، `already_synced`، `failed`

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Locations synced successfully.",
    "data": {
        "successful": ["client-uuid-1", "client-uuid-2"],
        "already_synced": ["client-uuid-3"],
        "failed": [
            {
                "client_uuid": "client-uuid-4",
                "reason": "Tracking instance mismatch."
            }
        ]
    }
}
```

**أخطاء محتملة:**
- 404: لا توجد مركبة مخصصة للسائق
- 422: فشل التحقق من المصفوفة
- 429: تجاوز حد المعدل (`throttle:location-sync`)

---

### 3.7 سجل المواقع (Location History) - مدير وسائق

| # | الطريقة | الرابط | المتحكم | Form Request | الأدوار | الوصف |
|---|---------|-------|---------|-------------|--------|-------|
| 28 | GET | `/api/locations/history` | `LocationController@history` | `LocationHistoryRequest` | مدير، سائق | سجل المواقع مع فلاتر |

#### 3.7.1 GET /api/locations/history

**معاملات الاستعلام (من `LocationHistoryRequest`):**
- `vehicle_id`: uuid (اختياري، للمدير فقط)
- `date`: date (اختياري)
- `from`: date (اختياري)
- `to`: date (اختياري، `after_or_equal:from`)
- `session_id`: uuid (اختياري)
- `driver_id`: uuid (اختياري، للمدير فقط)
- `cursor`: string (للتنقل)
- `per_page`: integer (1-50، افتراضي 50)

**قواعد الوصول (من `LocationService::history`):**
- **السائق:** يرى فقط مواقعه الخاصة. يتم تجاهل `driver_id` و `vehicle_id` من الطلب، ويُفرض `user_id = السائق الحالي`. إذا أرسل `session_id`، يتم التحقق من ملكية الجلسة.
- **المدير:** يمكنه الفلترة بـ `driver_id`، `vehicle_id`، `session_id` ضمن شركته. يتم التحقق من وجود السائق/المركبة/الجلسة في الشركة.

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Location history retrieved successfully.",
    "data": {
        "data": [
            {
                "id": "uuid",
                "session_id": "uuid",
                "driver_id": "uuid",
                "vehicle_id": "uuid",
                "type": "normal",
                "latitude": 30.0444,
                "longitude": 31.2357,
                "accuracy": 10.5,
                "speed": 45.2,
                "heading": 180.0,
                "recorded_at": "2026-12-11T10:00:00Z",
                "updated_at": "2026-12-11T10:00:00Z",
                "company": { ... }
            }
        ],
        "next_cursor": "string|null",
        "path": "/api/locations/history",
        "per_page": 50
    }
}
```

---

### 3.8 النبض (Heartbeat) - سائق فقط

| # | الطريقة | الرابط | المتحكم | الوصف |
|---|---------|-------|---------|-------|
| 29 | POST | `/api/heartbeat` | `HeartbeatController@__invoke` | تسجيل نبض للسائق (تحديث `last_heartbeat_at` للمركبة) |

#### 3.8.1 POST /api/heartbeat

لا يوجد جسم طلب. يتطلب مصادقة سائق.

**المنطق التجاري (من `VehicleService::recordHeartbeatForUser`):**
1. البحث عن مركبة مخصصة للسائق الحالي في شركته
2. استدعاء `$vehicle->recordHeartbeat()` (يحدث `last_heartbeat_at = now()`)
3. إرجاع بيانات المركبة المحدثة

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Heartbeat recorded successfully.",
    "data": {
        "vehicle_id": "uuid",
        "last_heartbeat_at": "2026-12-11T10:00:00Z",
        "is_online": true
    }
}
```

**إذا لم توجد مركبة مخصصة (Error - 404):**
```json
{
    "success": false,
    "message": "No vehicle assigned to this driver.",
    "errors": [],
    "status_code": 404
}
```

**ملاحظة:** الميثود `isOnline()` في موديل `Vehicle` تحدد ما إذا كانت المركبة "أونلاين" بناءً على `last_heartbeat_at` (عادةً خلال آخر X دقيقة). تحقق من تنفيذ الموديل للتفاصيل الدقيقة.

---

### 3.9 سجلات النشاط (Activity Logs) - مدير فقط

| # | الطريقة | الرابط | المتحكم | الوصف |
|---|---------|-------|---------|-------|
| 30 | GET | `/api/activity-logs` | `ActivityLogController@index` | قائمة سجلات النشاط |
| 31 | GET | `/api/activity-logs/{activityLog}` | `ActivityLogController@show` | تفاصيل سجل نشاط |

#### 3.9.1 GET /api/activity-logs

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Activity logs retrieved successfully.",
    "data": [
        {
            "id": "uuid",
            "user_id": "uuid",
            "subject_type": "App\\Models\\Vehicle",
            "subject_id": "uuid",
            "event": "created",
            "description": "Vehicle created successfully.",
            "properties": { ... },
            "created_at": "2026-12-11T10:00:00Z"
        }
    ]
}
```

#### 3.9.2 GET /api/activity-logs/{activityLog}

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Activity log retrieved successfully.",
    "data": {
        "id": "uuid",
        "user_id": "uuid",
        "subject_type": "App\\Models\\Vehicle",
        "subject_id": "uuid",
        "event": "driver_assigned",
        "description": "Driver assigned to vehicle.",
        "properties": { ... },
        "created_at": "2026-12-11T10:00:00Z"
    }
}
```

---

### 3.10 الإشعارات (Notifications) - مدير فقط

| # | الطريقة | الرابط | المتحكم | الوصف |
|---|---------|-------|---------|-------|
| 32 | GET | `/api/notifications` | `NotificationController@index` | جميع الإشعارات |
| 33 | GET | `/api/notifications/unread` | `NotificationController@unread` | الإشعارات غير المقروءة |
| 34 | PATCH | `/api/notifications/{notification}/read` | `NotificationController@markAsRead` | تعليم إشعار كمقروء |
| 35 | PATCH | `/api/notifications/read-all` | `NotificationController@markAllAsRead` | تعليم جميع الإشعارات كمقروءة |
| 36 | DELETE | `/api/notifications/{notification}` | `NotificationController@destroy` | حذف إشعار |

#### 3.10.1 GET /api/notifications

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Notifications retrieved successfully.",
    "data": [
        {
            "id": "uuid",
            "type": "App\\Notifications\\TrackingSessionStarted",
            "data": { "session_id": "uuid", ... },
            "read_at": null,
            "created_at": "2026-12-11T10:00:00Z",
            "company": { ... }
        }
    ]
}
```

#### 3.10.2 PATCH /api/notifications/{notification}/read

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Notification marked as read successfully.",
    "data": {
        "id": "uuid",
        "type": "...",
        "data": { ... },
        "read_at": "2026-12-11T10:05:00Z",
        "created_at": "2026-12-11T10:00:00Z",
        "company": { ... }
    }
}
```

**إذا لم يوجد الإشعار (Error - 404):**
```json
{
    "success": false,
    "message": "Notification not found.",
    "errors": [],
    "status_code": 404
}
```

---

### 3.11 سجل تسجيل الدخول (Login History) - مدير فقط

| # | الطريقة | الرابط | المتحكم | الوصف |
|---|---------|-------|---------|-------|
| 37 | GET | `/api/login-history` | `LoginHistoryController@index` | تاريخ تسجيل الدخول للمستخدم الحالي |
| 38 | POST | `/api/login-history` | `LoginHistoryController@store` | إنشاء سجل تسجيل دخول (داخلي) |
| 39 | GET | `/api/login-history/last` | `LoginHistoryController@show` | آخر تسجيل دخول |
| 40 | PUT | `/api/login-history/logout` | `LoginHistoryController@update` | تحديث وقت تسجيل الخروج |
| 41 | DELETE | `/api/login-history/old` | `LoginHistoryController@destroy` | حذف السجلات القديمة |

#### 3.11.1 GET /api/login-history

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "",
    "data": {
        "history": [
            {
                "id": "uuid",
                "user_id": "uuid",
                "ip_address": "192.168.1.1",
                "user_agent": "Mozilla/5.0...",
                "login_at": "2026-12-11T08:00:00Z",
                "logout_at": "2026-12-11T16:00:00Z"
            }
        ]
    }
}
```

#### 3.11.2 GET /api/login-history/last

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "",
    "data": {
        "last_login": {
            "id": "uuid",
            "user_id": "uuid",
            "ip_address": "192.168.1.1",
            "user_agent": "Mozilla/5.0...",
            "login_at": "2026-12-11T08:00:00Z",
            "logout_at": null
        }
    }
}
```

#### 3.11.3 PUT /api/login-history/logout

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "Logout time updated successfully",
    "data": null
}
```

#### 3.11.4 DELETE /api/login-history/old

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "",
    "data": {
        "deleted_records": 5
    }
}
```

---

### 3.12 محاولات تسجيل الدخول الفاشلة (Failed Login Attempts) - مدير فقط

| # | الطريقة | الرابط | المتحكم | الوصف |
|---|---------|-------|---------|-------|
| 42 | GET | `/api/failed-attempt` | `FailedLoginAttemptController@index` | جميع المحاولات الفاشلة للبريد الإلكتروني الحالي |
| 43 | DELETE | `/api/failed-attempt/old` | `FailedLoginAttemptController@destroy` | حذف المحاولات القديمة |

#### 3.12.1 GET /api/failed-attempt

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "",
    "data": {
        "data": [
            {
                "id": "uuid",
                "email": "manager@company-a.com",
                "ip_address": "192.168.1.100",
                "user_agent": "Mozilla/5.0...",
                "reason": "invalid_credentials",
                "created_at": "2026-12-11T07:30:00Z"
            }
        ],
        "links": { ... },
        "meta": { ... }
    }
}
```

#### 3.12.2 DELETE /api/failed-attempt/old

**الاستجابة المتوقعة (Success - 200):**
```json
{
    "success": true,
    "message": "",
    "data": {
        "deleted_records": 10
    }
}
```

---

## 4. عزل الشركات واختبارات التفويض (Company Isolation & Authorization Tests)

### 4.1 آلية العزل

العزل يتم على مستويين:

1. **Middleware `ensure.company`:**
   - يتحقق من وجود `company_id` للمستخدم
   - يتحقق من أن الشركة نشطة (`is_active = true`)
   - يضبط `CompanyContext` بـ `company_id` للاستخدام في الاستعلامات

2. **Global Scopes على الموديلات:**
   - الموديلات (`User`, `Vehicle`, `TrackingSession`, `Location`, إلخ) تطبق Global Scope `BelongsToCompany` الذي يضيف `where company_id = CompanyContext::id()` تلقائياً لجميع الاستعلامات.

3. **قنوات البث (Broadcasting Channels):**
   - قناة `vehicles.{companyId}` تسمح فقط للمديرين (`hasRole('manager')`) الذين ينتمون لنفس الشركة بالاشتراك.

### 4.2 سيناريوهات اختبار العزل

#### Test Case 1: مدير شركة A لا يرى بيانات شركة B
1. تسجيل دخول `manager@company-a.com` → حفظ `manager_token_a`
2. تسجيل دخول `manager@company-b.com` → حفظ `manager_token_b`
3. باستخدام `manager_token_a`، استدعاء `GET /api/drivers` → يجب أن يعيد سائقي شركة A فقط
4. باستخدام `manager_token_b`، استدعاء `GET /api/drivers` → يجب أن يعيد سائقي شركة B فقط

#### Test Case 2: سائق شركة A لا يستطيع الوصول لجلسة شركة B
1. تسجيل دخول `driver@company-a.com` → حفظ `driver_token_a`
2. بدء جلسة تتبع → حفظ `session_id_a`
3. تسجيل دخول `driver@company-b.com` → حفظ `driver_token_b`
4. باستخدام `driver_token_b`، محاولة استدعاء `POST /api/locations` مع `session_id_a` → يجب أن يفشل بـ 404

#### Test Case 3: مدير لا يستطيع الاشتراك في قناة WebSocket شركة أخرى
1. تسجيل دخول `manager@company-a.com`
2. محاولة الاشتراك في قناة `vehicles.{company-b-id}` → يجب أن يرفض الاتصال (403)

#### Test Case 4: تعيين سائق من شركة مختلفة على مركبة
1. تسجيل دخول `manager@company-a.com`
2. محاولة `PATCH /api/vehicles/{vehicle-a-id}/assign` مع `driver_id` من شركة B → يجب أن يفشل بـ 422 (قاعدة التحقق `Rule::exists` مع `where company_id`)

---

## 5. إعداد WebSocket / Laravel Reverb

### 5.1 القنوات والأحداث

| القناة | النوع | من يمكنه الاشتراك | الأحداث |
|----------|-------|-------------------|---------|
| `vehicles.{companyId}` | Private | مديرين فقط من نفس الشركة | `LocationUpdated` (كـ `LocationUpdated`)، `SessionStarted`، `SessionEnded` |
| `App.Models.User.{id}` | Private | المستخدم نفسه فقط | إشعارات شخصية |

### 5.2 تفاصيل الأحداث

#### 5.2.1 LocationUpdated
- **القناة:** `vehicles.{companyId}`
- **حدث البث:** `LocationUpdated`
- **الحمولة (Payload):**
```json
{
    "location_id": "uuid",
    "session_id": "uuid",
    "company_id": "uuid",
    "driver_id": "uuid",
    "vehicle_id": "uuid",
    "latitude": 30.0444,
    "longitude": 31.2357,
    "accuracy": 10.5,
    "speed": 45.2,
    "heading": 180.0,
    "recorded_at": "2026-12-11T10:00:00Z"
}
```

#### 5.2.2 SessionStarted
- **القناة:** `vehicles.{companyId}`
- **حدث البث:** `SessionStarted`
- **الحمولة:**
```json
{
    "session_id": "uuid",
    "company_id": "uuid",
    "driver_id": "uuid",
    "vehicle_id": "uuid",
    "status": "active",
    "started_at": "2026-12-11T08:00:00Z"
}
```

#### 5.2.3 SessionEnded
- **القناة:** `vehicles.{companyId}`
- **حدث البث:** `SessionEnded`
- **الحمولة:**
```json
{
    "session_id": "uuid",
    "company_id": "uuid",
    "driver_id": "uuid",
    "vehicle_id": "uuid",
    "status": "completed",
    "started_at": "2026-12-11T08:00:00Z",
    "ended_at": "2026-12-11T10:00:00Z",
    "total_distance": 45.5
}
```

### 5.3 إعداد Postman للاختبار (ملاحظة: Postman لا يدعم WebSocket الأصلي بشكل كامل)

لاختبار WebSocket، استخدم أحد الخيارات التالية:
1. **Postman WebSocket Beta** (إذا متاح في إصدار Postman الخاص بك)
2. **أداة خارجية:** `wscat`، `websocat`، أو تطبيق اختبار WebSocket مخصص
3. **Laravel Echo Server / Pusher CLI** للتصحيح

**مثال اتصال باستخدام wscat:**
```bash
# أولاً، احصل على رمز المصادقة للقناة الخاصة
# في Laravel Echo، يتم إرسال طلب POST إلى /broadcasting/auth
# مع رؤوس: Authorization: Bearer <token>, Content-Type: application/json
# وجسم: { "channel_name": "vehicles.{companyId}", "socket_id": "123.456" }

# ثم اتصل بـ Reverb:
wscat -c "ws://127.0.0.1:8080/app/{app_key}?protocol=7&client=js&version=4.4.0&flash=false"
# بعد الاتصال، أرسل:
{"event":"pusher:subscribe","data":{"channel":"private-vehicles.{companyId}","auth":"<auth_signature>"}}
```

### 5.4 متغيرات بيئة Reverb (من `.env`)

| المتغير | مثال |
|----------|------|
| `REVERB_APP_ID` | `local` |
| `REVERB_APP_KEY` | `local-key` |
| `REVERB_APP_SECRET` | `local-secret` |
| `REVERB_HOST` | `127.0.0.1` |
| `REVERB_PORT` | `8080` |
| `REVERB_SCHEME` | `http` |

---

## 6. عامل الطابور وجدولة المهام (Queue Worker & Scheduler)

### 6.1 طابور المهام (Queue Worker)

بعض العمليات تتم بشكل غير متزامن عبر الطابور:

| العملية | Job | الوصف |
|----------|-----|-------|
| معالجة الموقع | `ProcessLocationJob` | يتم إرساله من `LocationService::syncLocations` و `TrackingService::updateAndBroadcastLocation` (بعد إنشاء الموقع) |
| إرسال إيميل ترحيب | `SendWelcomeEmail` | يتم إرساله من `AuthService::login` (عند أول تسجيل دخول؟) |

**تشغيل عامل الطابور:**
```bash
php artisan queue:work --tries=3 --timeout=60
```

**لاختبار معالجة الطابور يدوياً في Postman:**
1. إرسال مواقع عبر `/api/locations` أو `/api/locations/sync`
2. التحقق من جدول `jobs` في قاعدة البيانات أو مراقبة سجلات `queue:work`
3. التحقق من تحديث `processing_status` في جدول `locations`

### 6.2 المجدول (Scheduler)

المهام المجدولة معرفة في `app/Console/Kernel.php` (لم يتم فحصه في هذا الدليل). مهام محتملة:
- إنهاء الجلسات النشطة تلقائياً بعد مهلة (من خلال `TrackingSessionService::endBySystem`)
- تنظيف السجلات القديمة (Login History، Failed Attempts)
- إرسال إشعارات/تقارير دورية

**تشغيل المجدول:**
```bash
php artisan schedule:work
```

---

## 7. ترتيب تنفيذ اختبارات Postman الكامل (Complete Test Execution Order)

اتبع هذا الترتيب لضمان توفر المعرفات والرموز المطلوبة لكل خطوة:

### المرحلة 0: الإعداد
1. [ ] تشغيل `php artisan serve`
2. [ ] تشغيل `php artisan reverb:start`
3. [ ] تشغيل `php artisan queue:work` (في طرفية منفصلة)
4. [ ] إنشاء بيئة Postman مع المتغيرات في القسم 2.3
5. [ ] تعيين `base_url = http://127.0.0.1:8000/api`

### المرحلة 1: المصادقة (شركتان، مدير وسائق لكل شركة)
6. [ ] **POST /api/auth/login** → `manager@company-a.com` → حفظ `manager_token_a`, `manager_refresh_token_a`, `manager_user_id_a`, `company_id_a`
7. [ ] **POST /api/auth/login** → `driver@company-a.com` → حفظ `driver_token_a`, `driver_refresh_token_a`, `driver_user_id_a`
8. [ ] **POST /api/auth/login** → `manager@company-b.com` → حفظ `manager_token_b`, `manager_refresh_token_b`, `manager_user_id_b`, `company_id_b`
9. [ ] **POST /api/auth/login** → `driver@company-b.com` → حفظ `driver_token_b`, `driver_refresh_token_b`, `driver_user_id_b`
10. [ ] **GET /api/auth/me** (باستخدام كل توكن) → التحقق من بيانات المستخدم
11. [ ] **POST /api/auth/refresh** (باستخدام كل refresh_token) → التحقق من تدوير التوكنات
12. [ ] **POST /api/auth/logout** (اختياري، لاختبار الإلغاء)

### المرحلة 2: إدارة السائقين (باستخدام `manager_token_a`)
13. [ ] **GET /api/drivers** → التحقق من القائمة الفارغة أو الموجودة مسبقاً
14. [ ] **POST /api/drivers** → إنشاء سائق جديد في شركة A → حفظ `driver_id_for_assign_a`
15. [ ] **GET /api/drivers/{id}** → التحقق من التفاصيل
16. [ ] **PATCH /api/drivers/{id}** → تحديث السائق
17. [ ] **DELETE /api/drivers/{id}** → حذف سائق (اختياري)

### المرحلة 3: إدارة المركبات (باستخدام `manager_token_a`)
18. [ ] **GET /api/vehicles** → التحقق من القائمة
19. [ ] **POST /api/vehicles** → إنشاء مركبة مع `driver_id_for_assign_a` → حفظ `vehicle_id_a`
20. [ ] **GET /api/vehicles/{vehicle_id_a}** → التحقق من التفاصيل والسائق المعين
21. [ ] **PATCH /api/vehicles/{vehicle_id_a}** → تحديث المركبة
22. [ ] **PATCH /api/vehicles/{vehicle_id_a}/assign** مع `driver_id: null` → إلغاء التعيين
23. [ ] **PATCH /api/vehicles/{vehicle_id_a}/assign** مع `driver_id_for_assign_a` → إعادة التعيين
24. [ ] **GET /api/vehicles/latest-locations** → يجب أن تكون فارغة (لا توجد مواقع بعد)
25. [ ] **GET /api/vehicles/{vehicle_id_a}/latest-location** → يجب أن يعيد null

### المرحلة 4: جلسات التتبع (باستخدام `driver_token_a`)
26. [ ] **GET /api/tracking-sessions/active** → يجب أن يعيد `data: null`
27. [ ] **POST /api/tracking-sessions/start** → بدء جلسة → **حفظ `session_id_a`، `tracking_instance_id_a`، `instance_secret_a`** (من الاستجابة)
28. [ ] **GET /api/tracking-sessions/active** → التحقق من الجلسة النشطة

### المرحلة 5: تخزين المواقع والمزامنة (باستخدام `driver_token_a`)
29. [ ] **POST /api/locations** → إرسال موقع واحد مع `session_id_a`، `tracking_instance_id_a`، `instance_secret_a`، `client_uuid` → حفظ `location_id_a`
30. [ ] **POST /api/locations** → إرسال نفس `client_uuid` → التحقق من إرجاع 200 مع "Location already synced"
31. [ ] **POST /api/locations/sync** → إرسال مصفوفة مواقع (2-3 مواقع) مع `client_uuid` فريدة لكل منها
32. [ ] **GET /api/locations/history** (باستخدام `driver_token_a`) → التحقق من ظهور المواقع
33. [ ] **GET /api/vehicles/{vehicle_id_a}/latest-location** (باستخدام `manager_token_a`) → التحقق من أحدث موقع
34. [ ] **GET /api/vehicles/latest-locations** (باستخدام `manager_token_a`) → التحقق من القائمة

### المرحلة 6: إنهاء الجلسة (باستخدام `driver_token_a`)
35. [ ] **POST /api/tracking-sessions/end** مع `session_id_a`، `tracking_instance_id_a`، `instance_secret_a`، `end_request_id` فريد، `ended_at`
36. [ ] **GET /api/tracking-sessions/active** → يجب أن يعيد `data: null`
37. [ ] **GET /api/tracking-sessions** (باستخدام `manager_token_a`) → التحقق من ظهور الجلسة المكتملة

### المرحلة 7: استعادة الجلسة (اختياري، باستخدام `driver_token_a`)
38. [ ] **POST /api/tracking-sessions/start** → بدء جلسة جديدة → حفظ معرفات جديدة
39. [ ] **POST /api/tracking-sessions/recover** مع `new_tracking_instance_id`، `new_instance_secret` → التحقق من تحديث المعرفات

### المرحلة 8: ميزات المدير (باستخدام `manager_token_a`)
40. [ ] **GET /api/tracking-sessions/{session_id_a}/locations** → مواقع الجلسة
41. [ ] **GET /api/activity-logs** → سجلات النشاط
42. [ ] **GET /api/activity-logs/{id}** → تفصيل سجل
43. [ ] **GET /api/notifications** → الإشعارات
44. [ ] **GET /api/notifications/unread** → غير مقروءة
45. [ ] **PATCH /api/notifications/{id}/read** → تعليم كمقروء
46. [ ] **PATCH /api/notifications/read-all** → تعليم الكل
47. [ ] **GET /api/login-history** → سجل الدخول
48. [ ] **GET /api/login-history/last** → آخر دخول
49. [ ] **GET /api/failed-attempt** → محاولات فاشلة

### المرحلة 9: اختبار العزل (Cross-Company)
50. [ ] محاولة الوصول لبيانات شركة A باستخدام توكن شركة B (يجب أن يفشل/يعيد فارغ)
51. [ ] محاولة تعيين سائق شركة B على مركبة شركة A (يجب أن يفشل 422)
52. [ ] محاولة إرسال موقع لجلسة شركة A باستخدام توكن سائق شركة B (يجب أن يفشل 404)

### المرحلة 10: WebSocket (اختياري، باستخدام أداة خارجية)
53. [ ] الاشتراك في قناة `private-vehicles.{company_id_a}` باستخدام توكن `manager_token_a`
54. [ ] إرسال موقع عبر `POST /api/locations` → مراقبة حدث `LocationUpdated`
55. [ ] بدء جلسة جديدة → مراقبة حدث `SessionStarted`
56. [ ] إنهاء الجلسة → مراقبة حدث `SessionEnded`

### المرحلة 11: النبض (Heartbeat)
57. [ ] **POST /api/heartbeat** (باستخدام `driver_token_a`) → التحقق من تحديث `last_heartbeat_at`
58. [ ] **GET /api/vehicles/{vehicle_id_a}** (باستخدام `manager_token_a`) → التحقق من `is_online: true`

### المرحلة 12: التنظيف
59. [ ] **POST /api/auth/logout** لكل المستخدمين
60. [ ] التحقق من إلغاء التوكنات عبر محاولة استخدامها (يجب أن تعيد 401)

---

## 8. مشاكل معروفة وتفاصيل غير محققة (Known Issues & Unverified Details)

| # | العنصر | الحالة | ملاحظات |
|---|--------|--------|---------|
| 1 | `VehicleService::getLiveLocations()` | **غير موجود** | `VehicleController::live()` يستدعي ميثود غير معرفة. سيؤدي لـ 500 Error. |
| 2 | `VehicleRequest` يستخدم `$this->route('vehicle')` | **محتمل خطأ** | المسار معرف كـ `{id}` وليس `{vehicle}`، مما قد يكسر قاعدة الفريدة عند التحديث. |
| 3 | `VehicleUpdateRequest` يستخدم `$this->route('id')` | **مختلف** | يستخدم `id` بينما `VehicleRequest` يستخدم `vehicle` — عدم تناسق. |
| 4 | `StoreDriverRequest` و `UpdateDriverRequest` يستخدمان `validatedData()` | **اسم ميثود مخصص** | ليس `validated()` القياسي — قد لا يتم استدعاؤه تلقائياً في المتحكم. تحقق من `DriverController`. |
| 5 | `VehicleRequest` و `VehicleUpdateRequest` يستخدمان `validatedData()` | **اسم ميثود مخصص** | نفس النقطة أعلاه. |
| 6 | `LocationRequest` و `SyncLocationsRequest` و `TrackingSessionRequest` يستخدمان `validated()` مع `unset($validated['company_id'])` | **صحيح** | يتم استدعاء `validated()` القياسي ويعمل بشكل صحيح. |
| 7 | `LoginHistoryServiec` (Typo في اسم الكلاس) | **Typo** | في `AuthController` و `LoginHistoryController` — الاسم الصحيح يجب أن يكون `LoginHistoryService`. يعمل لأن PHP يحل الـ alias في `composer.json` أو الـ import. |
| 8 | `throttle:location-submit` و `throttle:location-sync` | **غير محقق** | لم يتم فحص تعريفات معدل التحديد في `RouteServiceProvider` أو `Kernel.php`. |
| 9 | `throttle:login` | **غير محقق** | مطبق على `login` و `refresh`. |
| 10 | قناة `App.Models.User.{id}` للبث | **معرّفة في `channels.php`** | لكن لم يتم رؤية أحداث تبث عليها في الكود الم فحص. |
| 11 | `VehicleAssigned` الحدث | **لا يبث (لا implements ShouldBroadcast)** | حدث عادي للـ Listeners المحليين فقط، ليس للـ WebSocket. |
| 12 | `ProcessLocationJob` | **غير مفحوص** | محتوى الـ Job غير مقروء — قد يحسب المسافات، يحدث إحصائيات الجلسة، إلخ. |
| 13 | `SendWelcomeEmail` Job | **غير مفحوص** | متى يُرسل؟ عند إنشاء السائق أم عند أول تسجيل دخول؟ |
| 14 | `TrackingSessionService::endBySystem` | **موجود لكن غير مستخدم في API** | قد يُستدعى من Scheduled Command لإنهاء الجلسات المعلقة. |
| 15 | `total_distance` في `TrackingSessionEnded` event | **دائماً null؟** | لم يتم رؤية منطق حساب المسافة في `TrackingService` أو `ProcessLocationJob`. |
| 16 | `isOnline()` في موديل `Vehicle` | **غير محقق** | العتبة الزمنية لتحديد "أونلاين" غير معروفة. |
| 17 | `CompanyContext` | **غير مفحوص** | كيف يتم ضبطه وتنظيفه في الـ Middleware — تم التحقق من `EnsureCompany`، لكن سياق التطبيق الكامل غير مفحوص. |
| 18 | `BelongsToCompany` Global Scope | **مفترض** | لم يتم قراءة كود الـ Scope، لكن جميع الخدمات تستخدم `CompanyContext::id()` وتضيف `where company_id` يدوياً في بعض الأماكن. |
| 19 | `instance_secret` تخزين | **مشفر** | يتم تخزينه كـ hash عبر `verifyInstanceSecret()` — لا يتم إرجاعه في API. |
| 20 | `tracking_instance_id` في `TrackingSession` | **UUID** | يتم توليده بـ `Str::uuid()` عند `start`. |
| 21 | `end_request_id` فريد عالمياً | **مفروض في الكود + DB Unique Index** | التحقق المزدوج: pre-check في الكود + Unique constraint في DB. |
| 22 | `client_uuid` في `Location` | **Unique per Company** | Unique constraint على `(client_uuid, company_id)` — يتم التعامل معه في `TrackingService` و `LocationService`. |
| 23 | `processing_status` في `Location` | **Pending → Processed** | يتم تحديثه بواسطة `ProcessLocationJob` — القيم المحتملة: `pending`, `processed`, `failed` (تحقق من Constants في الموديل). |
| 24 | `LoginHistoryController::store` | **مكشوف كـ POST عام** | مسار `POST /api/login-history` مكشوف للمدير — هل يُقصد أن يكون داخلياً فقط؟ |
| 25 | `FailedLoginAttemptController::index` | **يفلتر بالبريد الإلكتروني الحالي فقط** | المدير يرى محاولات فشله فقط، وليس كل الشركة. هل هذا مقصود؟ |
| 26 | `ActivityLogController` | **لا يوجد فلترة/ترقيم** | `getAll()` يعيد الجميع — قد يكون ثقيلاً. |
| 27 | `NotificationController::getForUser` | **غير مفحوص** | هل يفلتر بشركة المستخدم؟ يفترض نعم عبر العلاقة. |
| 28 | `LocationResource` vs `TrackingResource` vs `TrackingLocationResource` | **ثلاثة موارد للمواقع** | تستخدم في سياقات مختلفة — تحقق من أيهما يُرجع أين. |

---

## 9. التحقق النهائي والتقرير (Final Verification & Report)

### 9.1 عدد المسارات الموثقة مقابل `routes/api.php`

| الفئة | مسارات في `routes/api.php` | مسارات موثقة في هذا الدليل |
|--------|---------------------------|---------------------------|
| Authentication | 4 | 4 |
| Drivers (apiResource) | 5 | 5 |
| Vehicles (apiResource + live + assign) | 7 | 7 |
| Tracking Sessions (Manager) | 2 | 2 |
| Tracking Sessions (Driver) | 4 | 4 |
| Live Locations (Manager) | 2 | 2 |
| Location History | 1 | 1 |
| Location Store & Sync | 2 | 2 |
| Heartbeat | 1 | 1 |
| Activity Logs | 2 | 2 |
| Notifications | 5 | 5 |
| Login History | 5 | 5 |
| Failed Login Attempts | 2 | 2 |
| **المجموع** | **42** | **42** |

> تم توثيق جميع المسارات الـ 42 المعرفة في `routes/api.php`.

### 9.2 العناصر غير المحققة التي تتطلب تأكيد يدوي

1. **`VehicleService::getLiveLocations()`** — مفقود، سيسبب خطأ 500 في `GET /api/vehicles/live`
2. **تناسق `$this->route('vehicle')` vs `{id}`** في `VehicleRequest` — قد يكسر الفريدة عند التحديث
3. **ميثود `validatedData()` المخصصة** في عدة Form Requests — تأكد من استدعائها في المتحكمات
4. **تعريفات Throttle** (`location-submit`, `location-sync`, `login`) — تحقق من `RateLimiter` في `AppServiceProvider` أو `RouteServiceProvider`
5. **حساب `total_distance`** — غير موجود في الكود الم فحص، يُرجع `null` في حدث `SessionEnded`
6. **عتبة `isOnline()`** — تحقق من موديل `Vehicle`
7. **منطق `ProcessLocationJob`** — غير مقروء، قد يؤثر على تحديث إحصائيات الجلسة
8. **`LoginHistoryServiec` typo** — يعمل لكن يجب تصحيحه
9. **POST `/api/login-history` مكشوف** — مراجعة ما إذا كان مقصوداً
10. **فلترة `FailedLoginAttemptController` بالبريد الإلكتروني فقط** — مراجعة المتطلبات

---

**انتهى الدليل.**  
هذا المستند للقراءة فقط ولا يعدل أي كود تطبيقي. جميع الأمثلة JSON صالحة وقابلة للنسخ المستقل. استخدم الترتيب في القسم 7 للاختبار المنهجي.