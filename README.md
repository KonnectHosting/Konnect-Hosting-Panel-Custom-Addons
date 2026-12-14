# GMod Toolkit 1.7.0

One self-contained addon for Addon Manager 2.0.1, Panel 1.15.1 and PHP 8.2/8.3.
Install the public package-folder URL in the manager's Install addon dialog.
GMod eggs are recognized automatically by egg name or the trusted `-game garrysmod` startup template. Optional admin settings support custom egg names.
Customers have separate **FastDL** (`/fastdl`), **Workshop** (`/workshop`) and
**Backdoor Scanner** (`/backdoor-scanner`) server pages. On Arix, remove the old GMod Toolkit sidebar entry and add the
new routes from the Editor's Missing Links list to your conditional Garry's Mod
category, then save. The old `/gmod-toolkit` bookmark redirects to Workshop.

Backdoor Scanner is **manual only**. It never intercepts, delays, restarts or
starts the game server. Select folders or individual files, then request a scan.
The default selects `/garrysmod/addons` only; clear it and enter a specific addon
folder to check a small change. Other available code locations are
`/garrysmod/lua`, `gamemodes`, `data`, `cfg` and `materials`. FastDL, backups,
engine trees and asset-only map/model/sound folders are excluded. Optional packed
mode inspects GMA/Workshop archives only inside selected locations; cache folders
must be selected explicitly. Archive transfers can include large asset files.

Cancel works while scanner work holds its lock. It writes a job-specific marker;
active file reads/helper processes stop at checkpoints, retain partial results,
and do not queue more work. The game process is unaffected. File managers can
**Disable scanner** for the server; re-enabling leaves it idle. Existing file-read
permissions control reports and manual scans; cancellation requires the requesting
user or a server operator. Settings require file read/create/update permissions.

Private caches reuse unchanged file metadata/analysis on later manual scans.
Choose **Recheck file contents** to download/hash selected code even when metadata
is unchanged. Rules/scope changes invalidate cache entries. Old automatic jobs
are retired on update, and old-rule findings are hidden until a customer requests
a new scan. No automatic scan runs on page open or after updating.

Normal command registration is not a high-priority finding. Command/HTTP loader
rules require input-to-execution evidence. A recognized first-statement admin
guard on the actual callback sender reduces the priority of that input flow;
unrelated or nested checks do not. Constant client effects and ordinary dynamic
Lua remain optional review indicators. Only high/critical findings are shown by
default; medium/low indicators can be shown explicitly. Findings require manual
review and do not establish that an addon is malicious.

Scans never execute, rewrite or delete source. Reports show file/member, line,
context and explanations, including possible script copying. This is static
analysis, not runtime monitoring or a guarantee. Limits retain partial results:
512 MiB loose-code reads plus a separate 4 GiB packed budget; 2 MiB/text input,
1 GiB/archive, 50,000 candidates and 2 hours. Overall server disk capacity is not
a scan-size limit. Caches/reports are private and survive page reloads.

Workshop shows a responsive collection grid with the actual Steam thumbnail,
title, description, download size, subscriber count and update date for each
addon. Metadata can be unavailable; the UI labels missing values and uses the
bundled generated cover as a fallback. Each customer's collection input is saved
for that server automatically after a short pause or leaving the field. Opening
the page fetches fresh Steam metadata; **Refresh collection** does the same
manually. Steam failures keep the last gallery and show a retry message.
Selection preferences are separate from the server's applied Lua and are private
to each customer/server. Existing applied collections seed the initial selection
on upgrade. Clearing the field clears the preference. Viewing, saving or refreshing
a selection never creates a Lua preview or writes a game file. Use **Preview
download Lua**, then Apply, to change the server file. Steam artwork loads directly in the browser from trusted HTTPS CDN
hosts; no arbitrary image proxy is exposed.

Workshop accepts Steam collection IDs/links, resolves nested GMod collections,
removes duplicate/cyclic references and previews the item list, changes, old Lua
and generated Lua. Apply writes only
`garrysmod/lua/autorun/server/gmod_toolkit_workshop.lua` using the existing Wings
file API. The 20 most recent previous versions are retained privately on the
Panel and can be previewed/restored. Previews belong to the requesting user and
server, expire after 15 minutes, and reject edits to the target file. Private,
unavailable and non-GMod Workshop items fail without applying partial Lua.

Workshop generates client-download Lua only. The server-mounting section and
Startup link have been removed. Steam credentials are never included in generated
Lua or public downloads.

FastDL is hosted on the **Panel** at
`https://YOUR-PANEL/fastdl/<random-per-server-token>/`. The addon uses existing
Wings APIs to create a private asset snapshot through the Panel's existing queue.
The completed preview shows added/changed/removed files before publication.
Publishing compresses raw assets into `.bz2` files and reuses validated precompressed
assets. It retains raw fallbacks and switches the public generation only when
every file succeeds. Opening the base URL shows publication status; **Test a
published file** checks a specific compressed download.
Later live source edits do not change an already-approved snapshot. To publish
new bytes, create another preview. URL rotation and revocation are built in.

FastDL reads only the dedicated **`/home/container/fastdl/`** upload directory.
On the FastDL page, click **Prepare upload folders** to create this layout through
the Panel's existing Wings file connection:

```text
fastdl/
  maps/
  materials/
  models/
  sound/
  particles/
  resource/fonts/
```

Upload raw assets or precompressed `asset.bz2` files using Files or SFTP, preserving
game-relative names. For example, `fastdl/maps/rp_example.bsp.bz2` publishes
`maps/rp_example.bsp.bz2` plus the raw `maps/rp_example.bsp` fallback.
For example, `fastdl/maps/rp_example.bsp` becomes `maps/rp_example.bsp` under
your public download URL. Folder preparation is idempotent and does not overwrite
uploads. Game assets under `garrysmod/` are never scanned, moved or copied by
FastDL. Files inside `addons/` or archives are not unpacked or published.
Compressed uploads are streamed through bounded bzip2 validation during preview;
corrupt/truncated streams, trailing data and multiple streams are rejected. The
inner asset path must pass the same allowlist: `.lua.bz2`, `.cfg.bz2`, `.gma.bz2`
and other private/unsupported files remain excluded. Keep either the raw or
compressed source for each asset; conflicting duplicate paths produce an error.
Workshop packaging uses the validated raw asset, never a `.bz2` member.
The UI links directly to `fastdl/` and to the server.cfg folder.

When updating from an older version, existing publications and their URLs remain
available. Unfinished previews from older source/asset formats are retired;
create a fresh preview using the dedicated `fastdl/` folder. Private Workshop
backups are preserved.

Click Preview FastDL changes, review the completed snapshot and publish it.
Your unique URL appears after the first successful publication, with buttons
to copy the URL and the `sv_downloadurl`/`sv_allowdownload`/`sv_allowupload`
settings for `/garrysmod/cfg/server.cfg`. Save the settings and restart the game
server, or apply the settings in its console now. Repeat preview/publication
after source changes. Rotating the URL requires updating server.cfg again.

## Choose FastDL or Workshop delivery

The FastDL page guides customers through upload, private preview, delivery choice
and game configuration. Publishing FastDL compresses only the approved snapshot.
**Creating the folder, uploading files and publishing do not enable FastDL in
the game. Customers must set `sv_downloadurl` in server.cfg**, save it and reload
the settings/restart the game server. The tool never writes server.cfg. Optional
resource.AddFile calls can be copied from the preview; their paths contain
neither the fastdl/ prefix nor the .bz2 suffix.

Alternatively, choose **Steam Workshop addon** after preparing a preview:

1. Choose the addon name and description. Upload a JPEG, PNG or WebP cover, or
   keep the generated default. The browser crops the cover to a 512 × 512 JPEG.
2. Build the package. No FastDL publication is required. The existing Panel queue
   verifies the private snapshot and builds a real CRC-checked GMAD v3 addon.
3. Download the private ZIP containing `addon.gma`, `preview.jpg`, `addon.json`,
   `description.txt` and `PUBLISHING.txt`. Only the creator with current file
   permissions can download it. It expires after one hour; a new preview replaces it.
4. Extract the ZIP on your PC and use Garry's Mod's **gmpublish** tool while
   signed into your own Steam account. Publishing instructions are included.
5. Add the published item to your Steam collection, reload that collection in
   the Panel Workshop page, review/apply its client-download Lua and restart the
   game server. Players then download that addon through Valve's CDN.

The Panel performs packaging. Steam upload and collection editing occur in the
customer's Steam account; the Panel never collects Steam passwords, sessions or
Steam Guard codes. Choosing Workshop does not change existing FastDL settings.
To use Workshop alone, the customer can clear their old sv_downloadurl setting
once their Workshop downloads are working.

GMA paths are lowercased to match the official publishing tool. Case collisions,
empty assets and files outside the GMod publisher's whitelist fail with an
explanation instead of producing a broken package. In particular, Workshop
fonts must be .ttf under resource/fonts/; .otf and unused .sw/.360/.xbox.vtx
variants cannot be exported. Failed builds preserve existing FastDL publications.
The incremental writer processes one asset per queue step and retries safely
without duplicating bytes. It needs only the existing Python 3 standard library.

FastDL hosts
resources requested by the game; custom assets may also need `resource.AddFile`
registration in private server Lua. Only maps, materials, models, sounds,
particles and resource fonts with approved extensions are eligible. Lua, cfg,
hidden/sensitive filenames, archives (including GMA/VPK), special files and
reported symbolic links are excluded. There is no live-directory alias or
arbitrary public file proxy. Assets in addon archives are not unpacked.

All runtime code is in this addon. There are no node daemons, node API keys,
node web-server changes, game-container installers or Proxmox changes. The
existing Panel Python 3 runtime supplies standard-library bzip2 compression;
the bounded helper is part of the addon, not a separate installation. The Panel
uses its own disk and bandwidth for snapshots and public downloads.

Customers need `file.read` AND `file.read-content` for previews/status, plus
`file.create` AND `file.update` for changes. Queue steps recheck the actor's
current permissions and server state. Authentication, session CSRF, two-factor
and per-server membership middleware are retained. Public routes serve only
approved immutable snapshot objects and require the addon to remain enabled.
Suspended/deleted servers and disabled eggs stop public downloads immediately
on the next request. Rotated/revoked URLs fail on the next request too.

Private state is retained in `storage/app/gmod-toolkit` on disable/delete.
Removing the addon reconstructs its routes/frontend through the manager; no
separate service remains. Re-enabling may resume retained valid publications.
Existing queue/status polling and queue retries provide recovery; duplicate/stale queue steps
are ignored. Each step handles one directory or one asset. Limits: 500 MiB per uploaded file and per expanded asset,
2 GiB total uploaded and 2 GiB expanded assets per server, 5000 files, 20,000 inspected entries, 4 MiB directory responses,
one hour per preparation/publication, and 15 minutes to approve a finished
preview. A 1 GiB free-space reserve protects the Panel. Transfer and bzip2 validation are separate queue steps, each below the existing
60-second manager worker timeout. Compression has independent CPU/memory/time limits. Expired private
previews are cleaned automatically. Previous publications survive failed builds.

This is a native Panel frontend package using the manager's panel-v1 profile.
It adds no package-manager dependencies. The host must already have the working
Panel queue and its matched frozen frontend dependencies. See the
source repository's verification record for executed tests and live-game checks.
