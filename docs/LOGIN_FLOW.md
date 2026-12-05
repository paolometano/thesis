# Login Flow Study Notes

## Normal login

```text
Login page
   |
   v
CSRF validation
   |
   v
Validate username/password/program
   |
   v
Check credentials
   |
   +---- failed ----> delay -> count attempt -> show error
   |
   +---- success ---> regenerate session ID
                         |
                         v
                    store role/program
                         |
                         v
                      dashboard
```

## Important files

- `home.php`: form and credential verification.
- `config/security.php`: session and authentication helpers.
- `config/app.php`: admin credentials and application constants.
- `index.php`: authenticated application routes.

## Important functions

- `initSession()`
- `generateCsrfToken()`
- `tryAuthenticate()`
- `loginUser()`
- `requireAuth()`
- `logoutUser()`

## Common mistake

Do not use a different form action for the login page unless that target file actually handles the POST request.

The current login form posts back to:

```text
home.php
```

This keeps failed login processing on the same validation page.
