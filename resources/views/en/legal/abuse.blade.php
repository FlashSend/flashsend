<x-legal-page title="Report abuse">
    <p>
        If you received a {{ config('filedrop.brand') }} link that contains illegal material (child abuse, malware, phishing,
        copyright infringement, intimate images shared without consent or anything else), please report it: we will review it without delay.
    </p>

    <h2>How to report</h2>
    <ol>
        <li><strong>From the download page:</strong> open the link and press <strong>"Report this file"</strong> below the file. This is the fastest way.</li>
        <li>
            <strong>By email:</strong> write to <a href="mailto:{{ $legal['abuse_email'] }}">{{ $legal['abuse_email'] }}</a> including:
            <ul>
                <li>the link, only the part up to <code>/t/…</code>. <strong>Do not send us the key</strong> after <code>#key=</code>: we do not need it to disable the link and, if you type it in the form, it is removed automatically. Keep the full link: the authorities may need it;</li>
                <li>why you believe the content is illegal;</li>
                <li>your name and email (optional, except for copyright infringement notices, where the law requires them);</li>
                <li>a statement that the information is, in good faith, accurate and complete.</li>
            </ul>
        </li>
    </ol>

    <h2>What happens next</h2>
    <ul>
        <li>If the content turns out to be illegal or contrary to the <a href="{{ route('legal.terms') }}">Terms of Service</a>, we disable or delete the link and delete the file, unless we keep the encrypted copy to establish the facts or for the authorities.</li>
        <li>Each connection can report the same link only once.
        @if ((int) config('filedrop.auto_disable_after_reports') > 0)
            After {{ (int) config('filedrop.auto_disable_after_reports') }} reports from different connections for child sexual abuse, malware or phishing the link is disabled automatically, pending review (the file can no longer be downloaded and we keep the encrypted copy). For other reasons we decide after reviewing them.
        @endif
        </li>
        <li>If the report concerns child sexual abuse, we immediately set aside the encrypted copy of the file. Until we have decided it is not deleted, either at expiry or at the request of the uploader, who can only turn the link off.</li>
        <li>If you left an email address, we will let you know the outcome.</li>
        <li>Child sexual abuse material is always reported to the authorities: the link stays disabled and we keep the encrypted copy of the file for them for at least {{ config('filedrop.hold_min_days') }} days.</li>
    </ul>

    <h2>Authorities</h2>
    <p>
        Single point of contact for Member State authorities, the European Commission and the European Board for Digital Services
        (Articles 11 and 12 of Regulation (EU) 2022/2065): <a href="mailto:{{ $legal['abuse_email'] }}">{{ $legal['abuse_email'] }}</a>.
        Accepted languages: Italian and English.
    </p>

    <p class="text-xs text-slate-500">
        You can also report child sexual abuse material directly to the Italian Postal Police at
        <a href="https://www.commissariatodips.it" rel="noopener" target="_blank">commissariatodips.it</a>,
        or to the hotline of your country listed by <a href="https://www.inhope.org" rel="noopener" target="_blank">INHOPE</a>.
    </p>
</x-legal-page>
