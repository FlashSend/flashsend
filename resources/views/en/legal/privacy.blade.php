@php($brand = config('filedrop.brand'))
<x-legal-page title="Privacy policy">
    <p>
        This policy explains which personal data <strong>{{ $brand }}</strong> ({{ $legal['site_url'] }}) processes when you use it,
        under Articles 13 and 14 of Regulation (EU) 2016/679 (GDPR). In short: <strong>no sign-up is needed, files are encrypted
        in your browser and the operator cannot read them</strong>; we only process the technical data needed to run the service and prevent abuse.
    </p>

    <h2>1. Data controller</h2>
    <p>
        {{ $legal['operator_name'] }}{{ $legal['operator_address'] ? ', '.$legal['operator_address'] : '' }}@if ($legal['operator_vat']), VAT no. {{ $legal['operator_vat'] }}@endif.<br>
        Email: <a href="mailto:{{ $legal['contact_email'] }}">{{ $legal['contact_email'] }}</a>.
    </p>

    <h2>2. The content of your files</h2>
    <p>
        The file and its name are encrypted in your browser with AES-256-GCM before they are sent. The key is only in the link
        (after <code>#key=</code>) and is never transmitted to the server. The operator and Cloudflare therefore only store encrypted data that
        they cannot read. If the file contains other people's personal data, you (the uploader) decide how and with whom to share it.
    </p>

    <h2>3. What data we process, why and for how long</h2>
    <table>
        <thead>
            <tr><th>Data</th><th>Purpose</th><th>Legal basis</th><th>Retention</th></tr>
        </thead>
        <tbody>
            <tr>
                <td>Encrypted file, encrypted name and file list, size, expiry, number of downloads and date of the first and last download, password (only as a bcrypt hash, if set)</td>
                <td>Providing the file transfer service and the download receipt to the sender (the receipt shows when and how many times the file was downloaded, not who downloaded it)</td>
                <td>Performance of the requested service (Art. 6(1)(b))</td>
                <td>Until the chosen expiry (1 to 30 days) or the download limit; then deleted automatically. If the link is disabled after an abuse report, we may keep the encrypted copy for as long as it is needed to establish the facts or by the authorities (art. 6.1.f and 6.1.c); for child sexual abuse material, at least {{ config('filedrop.hold_min_days') }} days (art. 14-ter of Italian Law 269/1998). While a report of child sexual abuse is still to be reviewed, this data and the encrypted copy may be kept past the expiry until we have reviewed it, even if the uploader asks to delete the file; the link stops working anyway</td>
            </tr>
            <tr>
                <td>File requests: encrypted title and message, number of files received, expiry, hash of the inbox token, hash of the creator's IP</td>
                <td>Letting whoever creates the request receive encrypted files from other people</td>
                <td>Performance of the requested service (Art. 6(1)(b)) and legitimate interest in security (Art. 6(1)(f))</td>
                <td>Until a few days after the request expires; received files follow their own expiry</td>
            </tr>
            <tr>
                <td>Optional feedback after sending (👍/👎 and comment): <strong>without</strong> IP, browser or link to the file sent</td>
                <td>Understanding what works and improving the service</td>
                <td>Legitimate interest (Art. 6(1)(f))</td>
                <td>At most 24 months. Do not write personal data in the comment</td>
            </tr>
            <tr>
                <td>Uploader's IP address, stored only as a cryptographic hash (HMAC) together with the transfer</td>
                <td>Blocking whoever uploads illegal material</td>
                <td>Legitimate interest in the security of the service and legal obligations (Art. 6(1)(f) and 6(1)(c))</td>
                <td>Same as the transfer; if we block uploads from a connection for abuse, the IP address or network stays in clear text in the block list until the block expires or is removed</td>
            </tr>
            <tr>
                <td>IP address and usage counters</td>
                <td>Anti-abuse limits (number of requests, daily upload volume). The totals for the whole site (bytes uploaded and downloaded) are only sums, with no IP addresses</td>
                <td>Legitimate interest (Art. 6(1)(f))</td>
                <td>At most 48 hours</td>
            </tr>
            <tr>
                <td>Visitor count: a code (HMAC) computed from the IP address with a random key that changes every day. The IP address is not stored for this purpose and we do not record which pages you visit</td>
                <td>Knowing how many different connections open the site each day, without cookies and without recognising anyone who comes back on another day</td>
                <td>Legitimate interest (Art. 6(1)(f))</td>
                <td>Codes and key are deleted automatically shortly after midnight (Italian time); only the number of visitors for the day remains</td>
            </tr>
            <tr>
                <td>History of deleted links: transfer identifier, upload date and deletion date. <strong>No</strong> IP address, file name or content</td>
                <td>Running the service and handling abuse</td>
                <td>Legitimate interest (Art. 6(1)(f))</td>
                <td>{{ config('filedrop.deleted_history_days') }} days after deletion</td>
            </tr>
            <tr>
                <td>Security log: full IP address, date and time, event type (upload, download, wrong password, blocks, reports, access to the admin area) and transfer identifier. <strong>Never</strong> keys, names or file content</td>
                <td>Security of the service, preventing and investigating abuse, requests from authorities</td>
                <td>Legitimate interest in security (Art. 6(1)(f)) and legal obligations (Art. 6(1)(c))</td>
                <td>{{ config('admin.security_log_days', 30) }} days, then deleted automatically; entries about a file kept after a report stay for as long as the file is kept, and those about a file with a report of child sexual abuse still to be reviewed stay until we have reviewed it. Accessible only to the operator and to the people the operator authorises (see below)</td>
            </tr>
            <tr>
                <td>Log of actions in the admin area: who acted (the operator or an authorised person), action, date, outcome and identifier of the transfer concerned</td>
                <td>Security of the admin area and review of decisions on reports</td>
                <td>Legitimate interest (Art. 6(1)(f))</td>
                <td>{{ config('admin.audit_log_days') }} days</td>
            </tr>
            <tr>
                <td>Technical session: IP address, browser type, security token</td>
                <td>Protecting forms (CSRF) and running the site</td>
                <td>Legitimate interest (Art. 6(1)(f))</td>
                <td>About 2 hours after your last visit</td>
            </tr>
            <tr>
                <td>Server error logs (may contain a transfer identifier and, when the lock for too many wrong passwords kicks in, the IP address)</td>
                <td>Security and troubleshooting</td>
                <td>Legitimate interest (Art. 6(1)(f))</td>
                <td>At most 30 days</td>
            </tr>
            <tr>
                <td>Abuse reports: reason, description, email (optional), hash of the reporter's IP</td>
                <td>Handling reports (Digital Services Act) and preventing repeated reports</td>
                <td>Legal obligation (Art. 6(1)(c)) and legitimate interest (Art. 6(1)(f))</td>
                <td>{{ (int) round(config('filedrop.report_retention_days') / 30) }} months; longer only while the file is kept after a report, or while a report of child sexual abuse is still to be reviewed</td>
            </tr>
            <tr>
                <td>Emails and messages you send us</td>
                <td>Replying to you</td>
                <td>Legitimate interest / your request (Art. 6(1)(b) and 6(1)(f))</td>
                <td>As long as needed to handle the request</td>
            </tr>
        </tbody>
    </table>
    <p>
        The history of your transfers and requests (links, keys and tokens) is saved only in your browser (localStorage) and is never sent to us:
        you can delete it from the list on the page or by clearing the site data in your browser.
        The same goes for an interrupted upload: its name, a fingerprint of the chosen files (names, sizes and dates), its key and its token stay in your browser so you can resume it, for {{ (int) config('filedrop.pending_ttl_hours') }} hours at most,
        and are deleted when the upload finishes or you delete it. The encrypted parts already uploaded are deleted if you cancel or do not resume in time.
        When we say the service is anonymous we mean that <strong>no account is needed</strong>: like almost every web service,
        we keep the IP address in the security log for {{ config('admin.security_log_days', 30) }} days (longer only for files kept after a report or with a report of child sexual abuse still to be reviewed).
        We do not use data for advertising or profiling, we do not sell it and we do not install third-party analytics or tracking tools: we only count anonymous daily totals, such as the number of visitors.
        We make no automated decisions that produce legal effects on you.
    </p>

    <h2>4. Providers (data processors)</h2>
    <ul>
        <li>
            <strong>Cloudflare, Inc.</strong> (USA) and its affiliates: storage of encrypted files (Cloudflare R2), content delivery network and
            site protection, anti-bot check (Turnstile) on the pages for uploading or requesting a file and in the report form. Cloudflare processes the IP address and technical connection data.
            Transfers to the United States rely on the EU-U.S. Data Privacy Framework, to which Cloudflare adheres, and on standard contractual clauses.
            Policy: <a href="https://www.cloudflare.com/privacypolicy/" rel="noopener" target="_blank">cloudflare.com/privacypolicy</a>.
        </li>
        <li>
            <strong>OVH SAS</strong> (France, OVHcloud): the server that runs the site, in a data centre in Madrid (Spain, European Union).
            Your IP address and your requests to the site pass through this server, and it holds the database and logs described in section 3.
            Files are not on the server: they are stored, encrypted, on Cloudflare R2.
        </li>
        <li>
            <strong>Register S.p.A.</strong> (Italy, Register.it): the email mailbox of the flashsend.it domain. It receives the emails you send us,
            for example to the abuse address.
        </li>
    </ul>
    <p>
        The site's scripts and fonts are served directly by {{ $brand }}. The exception is Cloudflare's anti-bot script,
        which runs in an isolated frame and cannot read the key to your files.
    </p>
    @if (config('filedrop.donate_url'))
        <p>
            The buttons for supporting the project lead to <strong>Ko-fi</strong> and are plain links: until you open them, Ko-fi receives nothing. If you donate,
            <a href="https://more.ko-fi.com/privacy" rel="noopener noreferrer" target="_blank">Ko-fi's privacy policy</a> applies.
        </p>
    @endif
    @if (config('filedrop.source_url'))
        <p>
            The links to the code on <strong>GitHub</strong> are plain links: until you open them, GitHub receives nothing. If you open them,
            <a href="https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement" rel="noopener noreferrer" target="_blank">GitHub's privacy statement</a> applies.
        </p>
    @endif
    @if (config('filedrop.telegram_url'))
        <p>
            The <strong>Telegram</strong> group buttons are plain links: until you open them, Telegram receives nothing. If you join the group,
            <a href="https://telegram.org/privacy" rel="noopener noreferrer" target="_blank">Telegram's privacy policy</a> applies and the other members can see your profile and your messages.
            Do not post links to your files in the group: they contain the key that opens them.
        </p>
    @endif
    <p>
        When an abuse report arrives, the operator may receive an alert on Telegram. It only gives the chosen reason and says whether the link is still active:
        it does not contain the link, the description, or the reporter's email or IP address.
    </p>
    <p>
        Besides the operator, only the people the operator authorises to help run the site can access the admin area
        (Art. 29 GDPR and Art. 2-quaterdecies of the Italian Privacy Code). They are bound by confidentiality, each has a personal account
        protected by a password and a code on their phone, and every action they take is logged under their name. The operator can remove their access at any time.
    </p>
    <p>Data may also be disclosed to the competent authorities when the law requires it.</p>

    <h2>5. Your rights</h2>
    <p>
        At any time you can ask for access to your data, rectification, erasure, restriction of processing and
        portability, and object to processing based on legitimate interest (Articles 15-22 GDPR), by writing to
        <a href="mailto:{{ $legal['contact_email'] }}">{{ $legal['contact_email'] }}</a>.
        Please note that, since there are no accounts, we may not be able to link the data to you:
        in that case, tell us the transfer link.
    </p>
    <p>
        You also have the right to lodge a complaint with the Italian Data Protection Authority, the <strong>Garante per la protezione dei dati personali</strong>
        (<a href="https://www.garanteprivacy.it" rel="noopener" target="_blank">garanteprivacy.it</a>), or with the authority of your country.
    </p>

    <h2>6. Cookies</h2>
    <p>We only use technical cookies, which need no consent. Details are in the <a href="{{ route('legal.cookies') }}">Cookie policy</a>.</p>

    <h2>7. Changes</h2>
    <p>We may update this policy: the current version is always on this page, with the date of the last update.</p>
</x-legal-page>
