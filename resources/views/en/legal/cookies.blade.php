<x-legal-page title="Cookie policy">
    <p>
        {{ config('filedrop.brand') }} uses <strong>only technical cookies</strong>, which are needed for the site to work and stay secure.
        We do not use profiling, advertising or analytics cookies, so your consent is not required and we show no banner
        (Article 122 of the Italian Privacy Code and the Italian Data Protection Authority guidelines of 10 June 2021).
    </p>

    <h2>Cookies we use</h2>
    <table>
        <thead>
            <tr><th>Name</th><th>Provider</th><th>Purpose</th><th>Duration</th></tr>
        </thead>
        <tbody>
            <tr>
                <td><code>{{ config('session.cookie') }}</code></td>
                <td>{{ config('filedrop.brand') }}</td>
                <td>Technical session: links requests from the same browser to protect forms</td>
                <td>{{ (int) config('session.lifetime') }} minutes</td>
            </tr>
            <tr>
                <td><code>XSRF-TOKEN</code></td>
                <td>{{ config('filedrop.brand') }}</td>
                <td>Protection against CSRF attacks (requests sent by other sites without your knowledge)</td>
                <td>{{ (int) config('session.lifetime') }} minutes</td>
            </tr>
            <tr>
                <td><code>locale</code></td>
                <td>{{ config('filedrop.brand') }}</td>
                <td>Remembers the language you chose with the switcher (EN | IT)</td>
                <td>1 year</td>
            </tr>
            <tr>
                <td><code>__cf_bm</code>, <code>cf_clearance</code> and similar</td>
                <td>Cloudflare</td>
                <td>Protecting the site from bots and attacks; Turnstile anti-bot check</td>
                <td>From 30 minutes to 1 year</td>
            </tr>
        </tbody>
    </table>

    <h2>Local storage</h2>
    <p>
        We do not use cookies for keys. To show you “Your recent transfers”, the download receipt and “Your requests”,
        the site saves the full links (with the key) and the tokens of your transfers and requests in your <strong>browser's localStorage</strong>.
        If an upload is interrupted, it also keeps its name, key, token and a fingerprint of the chosen files, so you can resume within {{ (int) config('filedrop.pending_ttl_hours') }} hours of starting it.
        They stay on your device, are never sent to us and are deleted automatically shortly after they expire;
        you can remove them earlier from the list on the page or by clearing the site data. On a shared computer, use a private window.
    </p>

    <h2>How to disable them</h2>
    <p>
        You can delete or block cookies in your browser settings. If you block technical cookies, uploading and downloading
        files may not work.
    </p>

    <p>For everything else see the <a href="{{ route('legal.privacy') }}">Privacy policy</a>.</p>
</x-legal-page>
