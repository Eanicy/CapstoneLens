# Role setup and login credentials

CapstoneLens has three application roles: student, faculty, and administrator. Run these commands from the project root after configuring the database.

```powershell
php artisan migrate
php artisan db:seed --class=RolesAndPermissionsSeeder
```

The seeder creates the roles and their permissions. It does **not** create login accounts or passwords.

## Create the role accounts

Use the following commands to create the recommended local/demo accounts. Each command securely prompts for a password; use a unique password of at least 12 characters. The password is stored as a hash in the database and is never displayed again.

```powershell
php artisan app:provision-user student@example.edu --name="Demo Student" --role=student
php artisan app:provision-user faculty@example.edu --name="Demo Faculty Member" --role=faculty
php artisan app:provision-user admin@example.edu --name="Demo Administrator" --role=administrator
```

You can also create a student through the **Register** page. New registrations automatically receive the `student` role.

## Login credential register

Record the passwords in your team password manager, not in this repository or this document. The email addresses below are the credentials created by the commands above.

| Role | Login email | Password |
| --- | --- | --- |
| Student | `student@example.edu` | Set interactively when provisioning; store privately. |
| Faculty | `faculty@example.edu` | Set interactively when provisioning; store privately. |
| Administrator | `admin@example.edu` | Set interactively when provisioning; store privately. |

Sign in at `/login` using the role's email and the password selected during provisioning.

## What each role can do

| Role | Access |
| --- | --- |
| `student` | Create, edit, submit, and view only their own proposals, assessments, and similarity reports; view published manuscripts. |
| `faculty` | View and review proposals explicitly assigned by an administrator; view published manuscripts. |
| `administrator` | Has every permission: user and role management, faculty assignment, repository operations, manuscript intake and publication, and audit-log access. |

## Managing roles after account creation

An administrator can open **Admin → Users** to assign one or more roles, activate or deactivate accounts, and open **Admin → Roles** to adjust permission mappings. Role changes take effect immediately.

To update an account from the command line, run the same provisioning command again with its email, role, and a new password. The command adds the specified role to the account; use the Admin → Users page when you need to remove or replace roles.

## Security notes

- Do not commit real passwords, database credentials, or `.env` files.
- Use non-production accounts and a private password manager for demonstrations.
- Change all demo passwords before exposing the application outside a trusted local environment.
