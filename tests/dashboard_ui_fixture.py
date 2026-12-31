#!/usr/bin/env python3
"""Disposable PHP/PostgreSQL dashboard fixture. Never points at the game or a paid service.

Require a fresh LOCAL PostgreSQL test administrator able to create databases; the script creates
its own uniquely named database and only drops that exact database if creation succeeded.
Use TOI_DASHBOARD_FIXTURE=1, PGHOST=127.0.0.1, PGPORT, PGUSER, PGPASSWORD.
"""
import json, hashlib, html, http.cookiejar, os, pathlib, re, secrets, shutil, socket, subprocess, tempfile, time, urllib.error, urllib.parse, urllib.request
from contextlib import contextmanager

ROOT = pathlib.Path(__file__).resolve().parents[1]
assert os.environ.get("TOI_DASHBOARD_FIXTURE") == "1", "Only run in a disposable PostgreSQL fixture."
assert os.environ.get("PGHOST") == "127.0.0.1", "Only loopback test database allowed."
assert os.environ.get("PGUSER") and os.environ.get("PGPASSWORD"), "Supply synthetic test database credentials."
assert re.fullmatch(r"[A-Za-z0-9_.-]{1,64}", os.environ["PGUSER"])
port = int(os.environ.get("PGPORT", "5432"))
db = "toi_dashboard_fixture_" + secrets.token_hex(5)
token = secrets.token_hex(24)
csrf = None
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def cmd(*args, env=None):
    return subprocess.run(args,cwd=ROOT,env=env,check=True,text=True,stdout=subprocess.PIPE,stderr=subprocess.PIPE).stdout
def sql(query, name=None):
    return cmd("psql","-X","-v","ON_ERROR_STOP=1","-At","-d",name or db,"-c",query).strip()
def ident(s):
    return "'" + str(s).replace("\\", "\\\\").replace("'", "\\'") + "'"
def hidden(content,name):
    match = re.search(r'name="' + re.escape(name) + r'" value="([^"]*)"',content)
    assert match, "Missing " + name
    return html.unescape(match.group(1))
def request(path, params=None, expected=200, headers=None):
    data = None if params is None else urllib.parse.urlencode(params,doseq=True).encode()
    req = urllib.request.Request(base+path,data=data,headers=headers or {})
    try:
        with opener.open(req,timeout=15) as res:
            code = res.status
            content = res.read()
    except urllib.error.HTTPError as exc:
        code = exc.code; content = exc.read()
    assert code==expected,(path,code,expected,content.decode(errors="replace")[:200])
    return content.decode(errors="replace")
def review(kind, action, *, ids=None, q="", gender="", source="", voice="", mode="manual", expected=200):
    args = {"csrf":csrf,"kind":kind,"operation":"review","selection_mode":mode,"bulk_action":action,
            "q":q,"gender":gender,"source":source,"voice":voice}
    if ids is not None: args["ids[]"] = ids
    return request("/ui/bulk_manage.php",args,expected)
def apply(kind, plan, *, confirm="yes", key=token, expected=200):
    return request("/ui/bulk_manage.php",{"csrf":csrf,"kind":kind,"operation":"apply","plan":plan,
              "confirm_review":confirm,"admin_token":key},expected)
def check(desc, truth):
    assert truth,desc; print("PASS",desc,flush=True)

# reserve an ephemeral port for the isolated PHP fixture only.
with socket.socket() as sock:
    sock.bind(("127.0.0.1",0)); http_port=sock.getsockname()[1]
base=f"http://127.0.0.1:{http_port}"
created=False
proc=None
try:
    cmd("createdb","--maintenance-db=postgres",db); created=True
    with tempfile.TemporaryDirectory(prefix="toi-dashboard-ui-fixture-") as tmp:
        tmp=pathlib.Path(tmp)
        conf=tmp/"config.php"
        # Explicit mock/default configuration, no external providers. Any nonlocal requests are blocked
        # in the test fixture by keeping every configured provider disabled and never testing a turn.
        conf.write_text("<?php return ["+
            f"'token'=>{ident(token)},'database'=>['host'=>'127.0.0.1','port'=>{port},'name'=>{ident(db)},'user'=>{ident(os.environ['PGUSER'])},'password'=>{ident(os.environ['PGPASSWORD'])}],"+
            "'llm'=>['mode'=>'mock'],'tts'=>['enabled'=>false,'voice'=>'PoolVoice'],'voice_hints'=>['female'=>['PoolVoice']],'stt'=>['enabled'=>false], 'memory'=>['enabled'=>false]];")
        conf.chmod(0o600)
        env={**os.environ,"EXAMPLE_AI_CONFIG":str(conf)}
        cmd("php","scripts/migrate.php",env=env)
        # Seed 42 filtered rows, an unrelated control, two profiles, real assignments, and three voice samples.
        sql("""INSERT INTO ex_npc_voices(npc_id,npc_name,kind,gender,voice,language,pitch,source)
               SELECT 'v-fixture-'||i,'Match '||i,'villager','female','UsedVoice','en',1.1,'operator'
               FROM generate_series(1,42) i;
               INSERT INTO ex_npc_voices(npc_id,npc_name,kind,gender,voice,source)
               VALUES ('v-fixture-control','Control','villager','male','UsedVoice','operator');
               INSERT INTO ex_profiles(name,tts_voice,is_default)
               VALUES ('Fixture default','UsedVoice',true),('Fixture unused',NULL,false);
               INSERT INTO ex_npc_profiles(npc_id,profile_id) SELECT 'v-fixture-control',id FROM ex_profiles WHERE name='Fixture default';
               INSERT INTO ex_turns(session_id,npc_id,role,text) VALUES ('fixture-session','v-fixture-control','npc','fixture memory');""")
        # Valid tiny PCM WAV stored privately, never uploaded.
        import wave
        voices=tmp/"voices"; voices.mkdir()
        for name in ("UsedVoice","PoolVoice","UnusedVoice"):
            path=voices/(name+".wav")
            with wave.open(str(path),"wb") as audio:
                audio.setnchannels(1); audio.setsampwidth(2); audio.setframerate(16000); audio.writeframes(b"\0\0"*100)
            data=path.read_bytes()
            sql(f"INSERT INTO ex_voice_samples(name,filename,bytes,sha256,forwarded) VALUES ('{name}','{name}.wav',{len(data)},'{hashlib.sha256(data).hexdigest()}',true)")
        logs=(tmp/"php.log").open("wb")
        proc=subprocess.Popen(["php","-S",f"127.0.0.1:{http_port}","-t",str(ROOT)],cwd=ROOT,env=env,stdout=logs,stderr=subprocess.STDOUT)
        for i in range(40):
            if proc.poll() is not None: raise AssertionError("Fixture PHP server exited")
            try:
                with socket.create_connection(("127.0.0.1",http_port),timeout=.2): break
            except OSError: time.sleep(.1)
        # Authenticated native-compatible portrait endpoint, synthetic fixed pixels only.
        npc_id="v-12345678-1234-1234-1234-123456789abc"
        def post_bio(pixels, auth=token, expected=200, field='portrait_rgb', extras=None):
            payload={"protocol":1,"npcs":[{"id":npc_id,"name":"Portrait fixture","role":"villager","bio":"Fixture", field:pixels}]}
            if extras: payload['npcs'][0].update(extras)
            req=urllib.request.Request(base+"/npc_bio.php",data=json.dumps(payload).encode(),headers={"Content-Type":"application/json","Authorization":"Bearer "+auth})
            try:
                with opener.open(req,timeout=15) as res: code=res.status; body=res.read()
            except urllib.error.HTTPError as exc: code=exc.code; body=exc.read()
            assert code==expected,(code,expected,body[:150])
            return json.loads(body)
        check("portrait requires API token", post_bio([0x123456]*64,auth="incorrect",expected=401))
        check("wrong portrait dimensions rejected", post_bio([0x123456]*63,expected=400))
        check("authenticated portrait stored",post_bio([0x123456]*64)["portraits_changed"]==1
              and sql("SELECT rgb_hex FROM ex_npc_portraits WHERE npc_id='"+npc_id+"'")=="123456"*64)
        check("unchanged portrait not rewritten",post_bio([0x123456]*64)["portraits_changed"]==0)
        with opener.open(base+"/ui/npc_portrait.php?npc_id="+npc_id,timeout=10) as res:
            image=res.read()
            check("local-only PNG portrait",res.headers["Content-Type"]=="image/png" and res.headers["Cache-Control"]=="no-store" and image[:8]==bytes([137,80,78,71,13,10,26,10]))
        check("portrait proxy refused",request("/ui/npc_portrait.php?npc_id="+npc_id,expected=403,headers={"X-Forwarded-For":"198.51.100.5"}))
        check("unsupported portrait clears only image",post_bio([])["portraits_changed"]==1 and sql("SELECT count(*) FROM ex_npc_bios WHERE npc_id='"+npc_id+"'")=="1")
        check("cleared portrait not served",request("/ui/npc_portrait.php?npc_id="+npc_id,expected=404))
        pixels=[-1]+[0x112233]*1023
        check("geometry requires API token",post_bio(pixels,auth="incorrect",expected=401,field="portrait_pixels"))
        for bad in ([0]*1023,[0]*1025,[-2]*1024,[16777216]*1024,[1.1]*1024,[True]*1024,["1"]*1024):
            check("reject geometry incorrect dimension/range/type",post_bio(bad,expected=400,field="portrait_pixels"))
        check("geometry and legacy cannot coexist in upload",post_bio(pixels,expected=400,field="portrait_pixels",extras={"portrait_rgb":[0]*64}))
        check("legacy portrait saved prior to geometry migration path",post_bio([0x123456]*64)["portraits_changed"]==1)
        check("geometry replaces legacy exactly",post_bio(pixels,field="portrait_pixels")["portraits_changed"]==1
            and sql("SELECT rgba_hex FROM ex_npc_portraits WHERE npc_id='"+npc_id+"'")=="00000000"+"112233ff"*1023
            and sql("SELECT rgb_hex IS NULL FROM ex_npc_portraits WHERE npc_id='"+npc_id+"'")=="t")
        check("geometry unchanged not rewritten",post_bio(pixels,field="portrait_pixels")["portraits_changed"]==0)
        import struct,zlib
        with opener.open(base+"/ui/npc_portrait.php?npc_id="+npc_id,timeout=10) as res:
            image=res.read()
            check("geometry dashboard response fixed RGBA PNG",res.headers["Content-Type"]=="image/png" and res.headers["Cache-Control"]=="no-store"
                and struct.unpack(">IIBBBBB",image[16:29])==(32,32,8,6,0,0,0))
            length=struct.unpack(">I",image[33:37])[0]
            raw=zlib.decompress(image[41:41+length])
            check("exact geometry transparent pixel and scanlines",raw==b"\0\0\0\0\0"+b"\x11\x22\x33\xff"*31+(b"\0"+b"\x11\x22\x33\xff"*32)*31)
        check("geometry explicit clear retains bio",post_bio([],field="portrait_pixels")["portraits_changed"]==1
            and sql("SELECT count(*) FROM ex_npc_bios WHERE npc_id='"+npc_id+"'")=="1")
        check("geometry cleared PNG refused",request("/ui/npc_portrait.php?npc_id="+npc_id,expected=404))
        check("legacy still accepts upload after geometry",post_bio([0x123456]*64)["portraits_changed"]==1)
        check("legacy clear remains compatible",post_bio([])["portraits_changed"]==1)

        page=request("/ui/bulk_manage.php?kind=assignments&q=Match&gender=female")
        csrf=hidden(page,"csrf")
        check("voice page server count and pagination", 'All 42 matching' in page and 'Showing 1–40 of 42' in page and 'v-fixture-control' not in page)
        # Optional real browser capture of synthetic fixture data; no provider requests.
        screenshot_dir=os.environ.get("TOI_DASHBOARD_SCREENSHOTS")
        browser=shutil.which("google-chrome") or shutil.which("chromium")
        if screenshot_dir and browser:
            dest=pathlib.Path(screenshot_dir); dest.mkdir(parents=True,exist_ok=True)
            targets={"dashboard-voices.png":"/ui/bulk_manage.php?kind=assignments&q=Match&gender=female",
                     "dashboard-profiles.png":"/ui/bulk_manage.php?kind=profiles",
                     "dashboard-samples.png":"/ui/bulk_manage.php?kind=samples"}
            for filename,route in targets.items():
                subprocess.run([browser,"--headless","--no-sandbox","--disable-dev-shm-usage","--disable-background-networking",
                    "--disable-default-apps","--no-first-run","--disable-extensions","--hide-scrollbars","--window-size=1440,1000",
                    f"--user-data-dir={tmp / 'chrome-fixture'}",f"--screenshot={dest / filename}",base+route],
                    check=True,timeout=60,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
                assert (dest/filename).is_file() and (dest/filename).stat().st_size>1000
            print("PASS captured actual disposable dashboard pages",flush=True)
        check("actual voice page second page", 'Showing 41–42 of 42' in request("/ui/bulk_manage.php?kind=assignments&q=Match&gender=female&page=2"))
        check("original routes reachable in navigation", "Profiles" in page and "Voice &amp; speech" in page and "NPC directory" in page)
        check("dashboard proxy header rejected", request("/ui/bulk_manage.php",expected=403,headers={"X-Forwarded-For":"198.51.100.5"}))
        check("bad csrf rejected", request("/ui/bulk_manage.php",{"csrf":"bad","kind":"assignments","operation":"review"},403))
        bad=review("assignments","reset",ids=["v-fixture-1","v-fixture-1"],expected=400)
        check("duplicate manual IDs rejected","Duplicate selection" in bad)
        page=review("assignments","reset",q="Match",gender="female",mode="all")
        plan=hidden(page,"plan")
        check("review lists all 42 actual matches", "Review 42 selected record(s)" in page and "v-fixture-control" not in page)
        # new matching record after review should not enter the signed selection.
        sql("INSERT INTO ex_npc_voices(npc_id,npc_name,kind,gender,voice,source) VALUES ('v-fixture-new','Match new','villager','female','UsedVoice','operator')")
        check("bad admin token rejected", "missing or wrong" in apply("assignments",plan,key="wrong",expected=403))
        check("explicit confirmation required", "explicitly confirm" in apply("assignments",plan,confirm="",expected=400))
        check("tampered plan rejected", "Invalid review" in apply("assignments",plan+"a",expected=400))
        check("all 42 matching reset, new/control untouched", "42 record(s) changed" in apply("assignments",plan) and
            sql("SELECT count(*) FROM ex_npc_voices WHERE voice IS NULL AND language IS NULL AND pitch IS NULL AND source='auto'")=="42"
            and sql("SELECT count(*) FROM ex_npc_voices WHERE voice='UsedVoice'")=="2")
        check("successful review cannot be replayed","Invalid review" in apply("assignments",plan,expected=400))
        # stale assignment changed between review/apply -> atomic reject entire selection.
        page=review("assignments","assign",ids=["v-fixture-1","v-fixture-2"],voice="UnusedVoice")
        plan=hidden(page,"plan")
        sql("UPDATE ex_npc_voices SET updated_at=now(),voice='OtherVoice' WHERE npc_id='v-fixture-2'")
        check("stale row aborts entire batch","changed since review" in apply("assignments",plan,expected=400)
              and sql("SELECT coalesce(voice,'NULL') FROM ex_npc_voices WHERE npc_id='v-fixture-1'")=="NULL")
        page=review("assignments","assign",ids=["v-fixture-1","v-fixture-2"],voice="UnusedVoice")
        check("manual bulk assign","2 record(s) changed" in apply("assignments",hidden(page,"plan"))
              and sql("SELECT count(*) FROM ex_npc_voices WHERE voice='UnusedVoice' AND source='operator'")=="2")
        # Server enforces hard limit, not the client checkbox.
        sql("INSERT INTO ex_npc_voices(npc_id,npc_name,kind,gender,voice,source) SELECT 'v-overflow-'||i,'Overflow','villager','neutral','UsedVoice','operator' FROM generate_series(1,251) i")
        check("over-limit server selection refused", "Narrow your filter" in review("assignments","reset",q="Overflow",mode="all",expected=400)
              and sql("SELECT count(*) FROM ex_npc_voices WHERE npc_name='Overflow' AND voice='UsedVoice'")=="251")
        # Profiles are distinct; deleting removes assignment but not NPC voice or history.
        pid=sql("SELECT id FROM ex_profiles WHERE name='Fixture default'")
        page=review("profiles","delete",ids=[pid])
        check("default profile and assignment shown explicitly","DEFAULT" in page and "1 assignments" in page)
        check("profile deletion cascades only profile assignment","1 record(s) changed" in apply("profiles",hidden(page,"plan")) and
            sql("SELECT count(*) FROM ex_npc_profiles")=="0" and sql("SELECT count(*) FROM ex_turns")=="1"
            and sql("SELECT count(*) FROM ex_npc_voices WHERE npc_id='v-fixture-control'")=="1")
        check("assigned/shared sample cannot be removed","Remove those references first" in review("samples","archive",ids=["UsedVoice"],expected=400))
        check("configured sample cannot be removed","Remove those references first" in review("samples","archive",ids=["PoolVoice"],expected=400))
        # Reset both newly assigned sample references before local removal.
        page=review("assignments","reset",ids=["v-fixture-1","v-fixture-2"])
        apply("assignments",hidden(page,"plan"))
        old=(voices/"UnusedVoice.wav").read_bytes()
        with opener.open(base+"/ui/voice_sample.php?name=UnusedVoice",timeout=10) as data:
            check("real local playback route returns WAV",data.headers["Content-Type"]=="audio/wav" and data.read()==old)
        check("sample path traversal rejected",request("/ui/voice_sample.php?name=../config.php",expected=404)=="")
        page=review("samples","archive",ids=["UnusedVoice"])
        check("removal review says provider unchanged","PocketTTS copies are untouched" in page)
        check("archive local sample and leave recoverable WAV","1 record(s) changed" in apply("samples",hidden(page,"plan")) and
            not (voices/"UnusedVoice.wav").exists() and sql("SELECT count(*) FROM ex_voice_samples WHERE name='UnusedVoice'")=="0"
            and any(p.read_bytes()==old for p in (voices/".removed").glob("*/UnusedVoice.wav")))
        check("unselected voice samples unaffected",(voices/"PoolVoice.wav").exists() and (voices/"UsedVoice.wav").exists())
        proc.terminate(); proc.wait(timeout=5); proc=None; logs.close()
finally:
    if proc is not None:
        proc.terminate()
        try: proc.wait(timeout=5)
        except subprocess.TimeoutExpired: proc.kill(); proc.wait()
    if created: cmd("dropdb","--maintenance-db=postgres",db)
print("PASS isolated dashboard HTTP, database and local voice archive fixture",flush=True)
