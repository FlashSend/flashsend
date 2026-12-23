@php($brand = config('filedrop.brand'))
<x-legal-page title="Terms of Service">
    <p>
        These Terms govern the use of <strong>{{ $brand }}</strong> ({{ $legal['site_url'] }}), a free service
        for sending files through a link. By using the service you accept these Terms. If you do not accept them, do not use the service.
    </p>

    <h2>1. Who runs the service</h2>
    <p>
        The service is run by <strong>{{ $legal['operator_name'] }}</strong>{{ $legal['operator_address'] ? ', '.$legal['operator_address'] : '' }}@if ($legal['operator_vat']), VAT no. {{ $legal['operator_vat'] }}@endif
        (the "operator"). Contact: <a href="mailto:{{ $legal['contact_email'] }}">{{ $legal['contact_email'] }}</a>.
        Abuse reports and requests from authorities: <a href="mailto:{{ $legal['abuse_email'] }}">{{ $legal['abuse_email'] }}</a>.
    </p>

    <h2>2. How it works</h2>
    <ul>
        <li>Your file is <strong>encrypted in your browser</strong> (AES-256-GCM) before it is uploaded. The key to decrypt it is only in the part of the link after <code>#key=</code>, which the browser never sends to the server.</li>
        <li>The operator and its providers (Cloudflare) only store the encrypted file and some technical data: <strong>they cannot see the content or the name of the file</strong>.</li>
        <li>Anyone with the full link can download the file. You decide who gets it: treat it like a key.</li>
        <li>The file is deleted automatically when it expires (after 1 to 30 days, as you choose) or, if set, after the maximum number of downloads. The exception is files disabled after a report: we may keep the encrypted copy to establish the facts or for the authorities (see the <a href="{{ route('legal.privacy') }}">Privacy policy</a>).</li>
        <li>Limits apply to file size and daily volume, plus a cap for the whole site ({{ \App\Services\TrafficCap::label() }}), and the operator may change them at any time. Once the cap is reached, {{ \App\Services\TrafficCap::countsDownloads() ? 'uploads and downloads' : 'new uploads' }} may be refused until it resets{{ \App\Services\TrafficCap::countsDownloads() ? ', even if a file expires in the meantime' : '; existing links can still be downloaded until they expire' }}.</li>
        @if (\App\Services\StorageBrake::limit() > 0)
            <li>If the stored files exceed {{ \App\Services\StorageBrake::label() }} in total, new transfers can only use the shorter expiries ({{ implode(' or ', \App\Services\StorageBrake::shortDays()) }} days) until space frees up. Existing links do not change.</li>
        @endif
    </ul>

    <h2>3. Who can use it</h2>
    <p>
        You must be of legal age, or use the service with the consent of a parent or guardian.
        The service is meant for personal, occasional use: it is not an archive or a backup.
    </p>

    <h2>4. What is not allowed</h2>
    <p>You alone are responsible for the files you upload and the links you share. You may not use the service to upload or distribute:</p>
    <ul>
        <li>child sexual abuse material or anything that exploits minors in any way (always reported to the authorities);</li>
        <li>viruses, malware, ransomware, spyware or other harmful software, even "for testing";</li>
        <li>phishing pages or files, scams or credential theft;</li>
        <li>content that infringes copyright, trademarks or other third-party rights (films, software, music, books without permission);</li>
        <li>intimate images or personal data of other people without their consent;</li>
        <li>content that incites violence, terrorism or hatred, or that is otherwise illegal in Italy or the European Union;</li>
        <li>spam or unsolicited mass mailings.</li>
    </ul>
    <p>
        You also may not circumvent the service limits (for example with bots, scripts or multiple connections), attack it,
        overload it or use it as hosting for another website or service.
    </p>

    <h2>5. Reports and removal</h2>
    <p>
        Anyone can report an illegal link with the <strong>"Report"</strong> button on the download page
        or by writing to <a href="mailto:{{ $legal['abuse_email'] }}">{{ $legal['abuse_email'] }}</a> (see <a href="{{ route('legal.abuse') }}">Report abuse</a>).
        The operator reviews reports without delay and, if it considers the content illegal or contrary to these Terms, may
        <strong>disable or delete the link and delete the file without notice</strong>, and block new uploads from the same connection.
        A link that receives several reports from different connections for serious content (child sexual abuse, malware, phishing)
        @if ((int) config('filedrop.auto_disable_after_reports') > 0)
            (currently {{ (int) config('filedrop.auto_disable_after_reports') }})
        @endif
         may be disabled automatically pending review.
    </p>
    <p>
        Since the service requires no registration, the operator cannot notify whoever uploaded the file: the link page
        will show that the file was removed. If you believe a removal was unjustified, write to
        <a href="mailto:{{ $legal['contact_email'] }}">{{ $legal['contact_email'] }}</a> with the link and your reasons.
    </p>
    <p>
        The operator cooperates with judicial and police authorities and, upon lawful request, provides the technical data it holds
        (described in the <a href="{{ route('legal.privacy') }}">Privacy policy</a>). Because of end-to-end encryption the operator does not hold the file keys.
    </p>

    <h2>6. No warranty</h2>
    <p>
        The service is provided free of charge, "as is", with no guarantee of availability, speed or file retention.
        Always keep a copy of your files: a file may become unavailable before it expires, for example because of failures or maintenance.
        The operator does not inspect files (they are encrypted) and does not guarantee that they are safe: whoever downloads a file does so
        at their own risk and should only open it if they trust the sender.
    </p>

    <h2>7. Liability</h2>
    <p>
        To the extent permitted by law, the operator is not liable for damages arising from the use of, or inability to use, the service,
        from the loss of files or from the content of files uploaded by users, except in cases of wilful misconduct or gross negligence. The operator acts as a
        provider of information storage (hosting) services under Regulation (EU) 2022/2065 (Digital Services Act) and Italian Legislative Decree 70/2003.
        You agree to indemnify the operator against third-party claims caused by files you uploaded in breach of these Terms.
    </p>

    <h2>8. Changes and discontinuation</h2>
    <p>
        The operator may change these Terms or the service limits, or discontinue the service, at any time.
        The current version is always on this page, with the date of the last update.
    </p>

    <h2>9. Governing law</h2>
    <p>
        These Terms are governed by Italian law. If you use the service as a consumer, the rights and the jurisdiction
        granted to you by law remain unaffected.
    </p>
</x-legal-page>
