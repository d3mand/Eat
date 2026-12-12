# Онлайн поръчки на храна (PHP + MySQL)

## Railway
1. New Project → Deploy from GitHub repo → това хранилище (Dockerfile се разпознава сам).
2. В същия проект: + Create → Database → MySQL.
3. В услугата на сайта → Variables:

```
MYSQLHOST=${{MySQL.MYSQLHOST}}
MYSQLPORT=${{MySQL.MYSQLPORT}}
MYSQLDATABASE=${{MySQL.MYSQLDATABASE}}
MYSQLUSER=${{MySQL.MYSQLUSER}}
MYSQLPASSWORD=${{MySQL.MYSQLPASSWORD}}
ADMIN_PASSWORD=измисли-дълга-парола
NOTIFY_EMAIL=вашият@имейл
RESEND_API_KEY=ключ-от-resend.com
```

4. Settings → Networking → Generate Domain.

Таблиците и менюто се създават автоматично.

- Сайт: `/`
- Поръчки: `/admin-orders.php`
- Проверка на базата: `/api/health.php`

Без имейл поръчките пак се записват и се виждат в панела.
Без потвърден домейн в Resend (MAIL_FROM) писма се пращат само до имейла на акаунта в Resend.
SMTP (SMTP_HOST, SMTP_PORT, SMTP_USERNAME, SMTP_PASSWORD) работи само на план Pro.
