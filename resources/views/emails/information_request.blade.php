<p>{{ $personName === '' ? 'Hello,' : "Hello {$personName}," }}</p>
<p>Your UAMS profile is missing some information. Please open the form below and fill in what is missing.</p>
<p><a href="{{ $formUrl }}">Complete your profile</a></p>
<p>If the link does not open, copy this address into your browser: {{ $formUrl }}</p>
<p>An editor reviews your answers before anything is published.</p>
