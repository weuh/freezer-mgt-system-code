# SubZero Android app

This Flutter client is for field officers, outlet managers, and technicians. Super admins continue to use the PHP web dashboard. The app uses the same PHP/MySQL data through JSON endpoints and does not connect to MySQL directly.

## Backend setup

1. Apply `database-migration-mobile-api.sql` to the existing `SubZero` database. Fresh installations using `database.sql` already include the token table.
2. Deploy the PHP project over HTTPS. The app API URL is the full URL to `api/mobile.php`, for example `https://example.org/coldspace/api/mobile.php`.
3. Use your existing user accounts. The mobile login rejects super-admin accounts.

The API offers `POST ?action=login`, `GET ?action=dashboard`, and `POST ?action=logout`. Authenticated requests use a bearer token. Repair reporting and technician actions use the existing `/faults` endpoint with the bearer token; browser-session requests continue to require their CSRF token. Tokens are stored hashed in the database and expire after 30 days.

## Run on Android

Install Flutter and Android Studio, then from this directory run:

```powershell
flutter create --platforms=android .
flutter pub get
flutter run --dart-define=API_BASE_URL=https://example.org/coldspace/api/mobile.php
```

For a release build, use your deployed HTTPS URL:

```powershell
flutter build apk --dart-define=API_BASE_URL=https://example.org/coldspace/api/mobile.php
```

Do not ship an HTTP endpoint or enable Android cleartext traffic in a release build. The dashboard explicitly identifies temperature readings as demo data; no sensor readings are returned by the API.
