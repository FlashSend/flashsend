<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['What does zero-knowledge mean?', 'That the service does not know the contents of the files it stores: it receives only encrypted data and does not have the key.'],
    ['If the key is in the link, can anyone with the link open the file?', 'Yes, the full link is the key. That is why you can add a password and a download limit, and why you should share it only with the recipient.'],
    ['Why does the part after the # never reach the server?', 'It is the fragment of the address. By standard, browsers use it only locally and do not include it in requests to the server.'],
    ['Is the password also used to encrypt the file?', 'No. The password (at least 8 characters, with letters and numbers) is an extra check the server makes before handing over the encrypted file. After too many wrong attempts the download locks for longer and longer. The encryption uses the random key in the link.'],
    ['Can I recover a file if I lose the link?', 'No. The key exists only in the link: without it nobody, us included, can decrypt the file.'],
]">
    <x-slot:lead>Plenty of services say "end-to-end encryption". Here is what actually happens to your file, step by step, and what we can still see.</x-slot:lead>

    <h2>Two kinds of "secure"</h2>
    <p>Many transfer services encrypt the file <strong>on its way</strong> (HTTPS) and <strong>on their disks</strong>. That's useful, but the service holds the keys: technically it can open the files, and it can be ordered to.</p>
    <p>With end-to-end encryption the file is encrypted <strong>on your device</strong> before it leaves and decrypted <strong>on the recipient's device</strong>. Everything in between, the server included, sees only a block of unreadable data.</p>

    <h2>What happens to your file, step by step</h2>
    <ol>
        <li><strong>A key is created.</strong> When you send a file, the browser generates a random 256-bit key with its built-in cryptography (Web Crypto). We never receive it.</li>
        <li><strong>The name is encrypted.</strong> The file name and type are encrypted, and so is the list if you send several files. The server doesn't know what they're called or how many there are.</li>
        <li><strong>The file is encrypted in blocks.</strong> It is split into 50 MB blocks, each encrypted with <strong>AES-256-GCM</strong> and its own initialization vector. GCM also adds an authentication code: if anyone changes a single byte, decryption fails instead of returning an altered file.</li>
        <li><strong>The order is protected.</strong> Each block carries its number and a "last block" marker, tied to the encryption. Blocks can't be swapped, removed or cut off without the recipient's browser noticing.</li>
        <li><strong>Upload.</strong> The encrypted blocks go straight to storage (Cloudflare R2) through signed, temporary addresses.</li>
        <li><strong>The link.</strong> You get a link like <code>/t/code#key=…</code>. The key comes after the <code>#</code>, in the fragment, which browsers never send to the server.</li>
        <li><strong>Download.</strong> The recipient's browser downloads the encrypted blocks and decrypts them one at a time, checking each one.</li>
    </ol>

    <h2>What we see and what we don't</h2>
    <table>
        <thead><tr><th>We see</th><th>We don't see</th></tr></thead>
        <tbody>
            <tr><td>The size of the encrypted file</td><td>The contents of the file</td></tr>
            <tr><td>When it was uploaded and when it expires</td><td>The file's name and type</td></tr>
            <tr><td>How many times and when it was downloaded</td><td>The decryption key</td></tr>
            <tr><td>Whether it has a password (which reaches us over HTTPS only to be checked)</td><td>The saved password: we keep only a hash</td></tr>
            <tr><td>The IP address of whoever uploads and downloads, for daily limits and against abuse: it stays in the security log for {{ config('admin.security_log_days', 30) }} days, then it's deleted (longer only for files kept after an abuse report)</td><td>Who the recipient is</td></tr>
        </tbody>
    </table>

    <h2>The limits, plainly</h2>
    <ul>
        <li><strong>The link is the key.</strong> Anyone with the full link can open the file. Add a password if the link could end up in the wrong hands.</li>
        <li><strong>No recovery.</strong> If you lose the link, the file is lost: we have no copy of the key.</li>
        <li><strong>The code runs in your browser.</strong> You are trusting the JavaScript the page loads. The encryption code is there for anyone to read, the libraries are served from our own domain, and you can check their fingerprints on the <a href="{{ route('security') }}">Security</a> page.</li>
    </ul>

    <p>Want to see it for yourself? <a href="{{ route('home') }}">Send a file</a> and look at the link: the whole key is right there, after the <code>#</code>.</p>
</x-seo-page>
