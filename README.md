# FlashSend

End-to-end encrypted file sharing, running at **[flashsend.it](https://flashsend.it)**.

Files are encrypted in your browser and uploaded straight to Cloudflare R2. The key travels only in the part of the link after `#`, which browsers never send to the server. This code is here so you can check that yourself.

*In italiano: condivisione di file cifrata nel browser. Commenti del codice e [guida tecnica](docs/FILEDROP.md) sono in italiano.*

- Up to 30 GB per transfer, several files or folders in one link, no account
- Links last from 1 to 30 days, with optional password and download limit
- File requests: send a link and receive encrypted files that only you can open
- Pause and resume, in-browser preview, delivery receipt, English and Italian

## How the encryption works

The code to read first is [`public/js/filedrop-crypto.js`](public/js/filedrop-crypto.js). It has no dependencies and uses the browser's Web Crypto API.

1. The browser creates a random **AES-256-GCM** key for each transfer.
2. The file is split into 50 MB chunks. Each chunk gets a random 12-byte IV and a 16-byte authentication tag. The chunk's position and an "is last" flag are authenticated too, so reordering, duplicating or truncating chunks makes decryption fail.
3. File names, types and the file list are encrypted with the same key.
4. Encrypted chunks go from the browser to R2 through short-lived signed URLs. The Laravel server signs those URLs and never handles the file's bytes.
5. The link is `https://…/t/{id}#key=…`. The recipient's browser reads the key from the fragment, downloads the encrypted file and decrypts it locally.

**File requests** use an ECDH P-256 key pair made by the requester. The uploader's browser wraps the file key for that public key (ECDH, HKDF-SHA256, AES-GCM). The private key exists only in the requester's inbox link.

The server does see: transfer size, dates, download counts, IP addresses (for abuse limits and a 30-day security log), and a password when one is set. The password is checked on the server and stored as a hash. It controls access to the download and is **not** part of the encryption key.

## Limits you should know about

- **You trust the code the site serves on each visit.** That is true of every web app that encrypts in the browser. A changed or compromised server, or the Cloudflare network in front of it, could send different JavaScript.
- **Anyone with the full link can open the file**, unless a password or download limit stops them first.
- An infected device can read files before encryption or after decryption.
- There is no forward secrecy and no sender authentication: the link does not prove who sent it.
- No independent security audit has been carried out.

## Check the live site against this code

The [security page](https://flashsend.it/sicurezza) lists the SHA-256 of each script the public pages load. Compare it with this repository:

```bash
sha256sum public/js/*.js public/js/vendor/*.js
curl -s "https://flashsend.it/js/filedrop-crypto.js?$(date +%s)" | sha256sum   # the date skips cached copies
```

`admin.js` is used only by the admin area and is not on that page. This check covers the script files only. It does not cover the JavaScript written inside the pages (in `resources/views`), which runs the interface and, on some pages, reads or builds the link with the key and passes the key to those files. Nor does it cover the code running on the server, which nobody can verify from outside.

## Run it

You need PHP 8.2 or later with SQLite, Composer, and a private Cloudflare R2 bucket. There is no JavaScript build step.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve            # http://localhost:8000
php artisan schedule:work    # in a second terminal: expiry and clean-up
```

Then:

1. Put your `CLOUDFLARE_R2_*` credentials in `.env`.
2. Set the bucket's CORS rules from [`docs/r2-cors.json`](docs/r2-cors.json), with your own domain. `ETag` must stay exposed.
3. Add the lifecycle rules in the [technical guide](docs/FILEDROP.md) (in Italian).

Before putting your own copy online, set `APP_ENV=production`, `APP_DEBUG=false`, your own `FILEDROP_OPERATOR_*`, contact and abuse addresses, and Turnstile keys. Rewrite the legal pages too: they describe flashsend.it, not your service.

Tests need no credentials:

```bash
php artisan test
node --test tests/js/*.test.mjs    # browser scripts: encryption, upload, pause and resume (Node 22 or later, nothing to install)
```

## Security issues

Please report them privately to **assistenza@flashsend.it**, not in a public issue.

## Licence

FlashSend is free software under the [GNU Affero General Public License v3.0](LICENSE). You may use, study, change and share it. If you run a modified version as an online service, you must offer its source code to the people who use it.

The FlashSend name and logo are not covered by that permission: please use your own for your copy. Third-party components keep their own licences.

## Third-party code

See [THIRD_PARTY.md](THIRD_PARTY.md).
