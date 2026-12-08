# SILONG

## How to install and run

1. Install XAMPP, then start **Apache** and **MySQL** in the XAMPP Control Panel. PHP must have the `pdo_mysql` and `openssl` extensions enabled.
2. Place the project folder at `C:\xampp\htdocs\silong`.
3. Open phpMyAdmin at [http://localhost/phpmyadmin](http://localhost/phpmyadmin) and import `database.sql`. Then select the `silong_db` database and import `DatabaseSeed.sql` to add the sample records.
4. Create `C:\xampp\silong_private\.env` by copying `private_example\env.example` and renaming the copy to `.env`.
5. Open Command Prompt in `C:\xampp\htdocs\silong` and run:

   ```text
   C:\xampp\php\php.exe setup\GenerateKey.php
   ```

   Copy the printed `APP_ENCRYPTION_KEY=...` line into `C:\xampp\silong_private\.env`. Add your MySQL password as `DB_PASS` if your MySQL account uses one. Keep a secure backup of the encryption key; encrypted tenant information cannot be read without it.

6. Encrypt the fictional sample emergency contacts and check the setup:

   ```text
   C:\xampp\php\php.exe setup\EncryptDemoData.php
   C:\xampp\php\php.exe setup\CheckSetup.php
   ```

   The setup check should report **All checks passed**.

7. Open [http://localhost/silong](http://localhost/silong) in your browser.

## Test accounts

These accounts use fictional demo data and are for classroom testing only.

| Role | Username | Password |
|---|---|---|
| Administrator | `admin` | `Admin@123` |
| Staff | `staff` | `Staff@123` |
| Tenant portal | `juan` (TNT-0001) or `ana` (TNT-0004) | `Tenant@123` |

Do not expose the demo system publicly with these passwords.
