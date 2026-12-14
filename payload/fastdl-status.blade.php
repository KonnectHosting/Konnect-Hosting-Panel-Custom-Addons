<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>FastDL download status</title></head>
<body style="font-family:system-ui,sans-serif;background:#131a20;color:#edf0f5;margin:3rem auto;padding:0 1rem;max-width:48rem;line-height:1.6;overflow-wrap:anywhere">
<h1>FastDL download status</h1>
@if ($files > 0)
<p>Ready: {{ $files }} published {{ $files === 1 ? 'asset' : 'assets' }}.</p>
<p>This is the base URL for <code>sv_downloadurl</code>. The game downloads individual files beneath this address, such as <code>maps/example.bsp.bz2</code>.</p>
<p><a style="color:#93c5fd" href="{{ $testUrl }}">Test a published download</a></p>
@else
<p>No files have been published at this address.</p>
<p>The server owner needs to preview the uploaded assets and publish FastDL downloads in the Panel.</p>
@endif
<p>Base URL: <code>{{ $url }}</code></p>
</body></html>
