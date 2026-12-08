<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceEnrollmentInvitation;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DeviceAdmission;
use App\Services\DeviceApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DeviceEnrollmentInvitationController extends Controller
{
    public function issue(Request $request, DeviceApprovalService $devices, AuditLogger $audit): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $token = Str::random(64);

        $invitation = DB::transaction(function () use ($request, $devices, $audit, $data, $token): DeviceEnrollmentInvitation {
            abort_unless(DeviceAdmission::isOpen(lock: true), 409, 'Hãy mở tiếp nhận máy trước khi tạo liên kết.');
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $member = User::query()->lockForUpdate()->findOrFail((int) $data['user_id']);
            abort_unless($actor->isOwner(), 403);
            abort_unless($member->is_active && ! $member->isOwner() && is_string($member->phone) && $member->phone !== '',
                422, 'Chỉ cấp liên kết cho thành viên đang hoạt động và đã có số điện thoại.');
            $devices->assertNoOtherPendingRequest($member);

            DeviceEnrollmentInvitation::query()->where('user_id', $member->id)
                ->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())
                ->update(['revoked_at' => now()]);

            $invitation = DeviceEnrollmentInvitation::create([
                'user_id' => $member->id,
                'issued_by' => $actor->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addMinutes(30),
            ]);
            $audit->record($actor, 'device_enrollment_invitation.issued', 'device_enrollment_invitation', $invitation->id,
                ['user_id' => $member->id]);

            return $invitation;
        }, 3);

        return response()->json([
            'url' => url('/device-enrollment/'.$token),
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ], JsonResponse::HTTP_CREATED)->header('Cache-Control', 'no-store');
    }

    public function cleanup(Request $request, User $member, \App\Services\MemberDeviceCleanup $cleanup): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(['mode'=>['required','in:revoked,all']]);
        return response()->json($cleanup->run($member,$data['mode'],$request->user()));
    }

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isOwner(), 403);

        return $this->ownerPage();
    }

    public function show(Request $request, ?string $invitation = null): Response
    {
        abort_unless($invitation === null || preg_match('/^[A-Za-z0-9]{64}$/', $invitation) === 1, 404);

        return response($this->invitationPage($invitation))
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->header('Vary', 'Cookie');
    }

    public function ownerPage(): Response
    {
        return response($this->ownerPageHtml())
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    private function invitationPage(?string $invitation): string
    {
        $token = json_encode($invitation, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

        return '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="referrer" content="no-referrer"><title>Tăng tốc</title><meta name="apple-mobile-web-app-title" content="Tăng tốc"><link rel="apple-touch-icon" sizes="180x180" href="/app-icons/tang-toc-runner-180.png"><link rel="icon" type="image/png" href="/app-icons/tang-toc-runner-192.png"><style>'.$this->styles().'</style></head><body><main class="card"><h1>Xác nhận</h1><p id="message">Tiếp tục trên máy này.</p><form id="device-form"><label>Tên máy<input id="device-name" maxlength="120" required></label><button class="primary" type="submit">Tiếp tục</button></form><button id="register" class="primary" hidden>Xác thực trên máy này</button><p id="code" class="code" hidden></p><p id="error" class="error" role="alert"></p></main><script>'.$this->invitationScript($token).'</script></body></html>';
    }

    private function ownerPageHtml(): string
    {
        return '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow,noarchive"><title>Nhà kho</title><style>'.$this->styles().'</style></head><body><main class="card"><h1>Cấp máy</h1><label class="switch"><input id="open" type="checkbox"><span>Cho phép cấp máy</span></label><p id="gate-status">Đang kiểm tra…</p><p>Chọn thành viên đã có trong danh sách.</p><label>Thành viên<select id="member"><option value="">Đang tải…</option></select></label><button id="issue" class="primary" disabled>Tạo mã QR mời</button><details><summary>Quản lý máy của thành viên</summary><button id="clean-old" type="button">Xóa máy đã thu hồi</button><button id="clean-all" type="button">Xóa tất cả máy để cấp mới</button></details><div id="result" hidden><p id="recipient"></p><canvas id="invite-qr" hidden aria-label="Mã QR đăng ký thiết bị" style="max-width:100%;height:auto"></canvas><p id="expiry"></p><button id="share" type="button" hidden>Chia sẻ lời mời</button><details><summary>Liên kết dùng một lần</summary><label>Liên kết dùng một lần<input id="url" readonly></label><button id="copy" type="button">Sao chép</button></details></div><section><h2>Yêu cầu đang chờ</h2><button id="refresh" type="button">Tải lại</button><div id="requests"></div></section><p id="message" role="status"></p><p id="error" class="error" role="alert"></p><a href="/">Quay lại</a></main><script src="/enrollment-static/qr-v1.js"></script><script>'.$this->ownerScript().'</script></body></html>';
    }

    private function styles(): string
    {
        return '*,*:before,*:after{box-sizing:border-box}body{margin:0;min-height:100vh;background:#f4f5f7;color:#18212d;font:16px -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;display:grid;place-items:center;padding:20px}.card{width:min(100%,420px);background:#fff;border-radius:18px;padding:24px;box-shadow:0 8px 32px #10182812}h1{font-size:22px;margin:0 0 12px}p{line-height:1.45;color:#526071}label{display:block;font-size:14px;margin:18px 0}input,select{display:block;width:100%;margin-top:8px;padding:13px;border:1px solid #cbd2dc;border-radius:10px;background:#fff;color:#18212d;font:inherit}button{width:100%;padding:14px;border:0;border-radius:10px;background:#245de8;color:#fff;font:inherit;font-weight:600;margin-top:12px}button:disabled{opacity:.55}.error{color:#b42318}.code{font-size:23px;font-weight:700;letter-spacing:.18em}.card>a{display:block;text-align:center;margin-top:20px;color:#245de8;text-decoration:none}.switch{display:flex;align-items:center;gap:12px}.switch input{width:22px;height:22px;margin:0}';
    }

    private function invitationScript(string|false $token): string
    {
        $token = $token ?: 'null';

        return 'const invite='.$token.';const form=document.querySelector("#device-form"),nameInput=document.querySelector("#device-name"),registerButton=document.querySelector("#register"),message=document.querySelector("#message"),error=document.querySelector("#error"),code=document.querySelector("#code");nameInput.value=/iPhone|iPad/.test(navigator.userAgent)?"iPhone":/Android/.test(navigator.userAgent)?"Android":"Trình duyệt mới";let state="none",timer=null;function csrf(){const c=document.cookie.split("; ").find(x=>x.startsWith("XSRF-TOKEN="));return c?decodeURIComponent(c.slice(11)):""}async function call(path,body){const headers={Accept:"application/json"};if(body){headers["Content-Type"]="application/json";headers["X-XSRF-TOKEN"]=csrf()}const r=await fetch(path,{method:body?"POST":"GET",credentials:"same-origin",cache:"no-store",headers,body:body?JSON.stringify(body):undefined});if(!r.ok){if(r.status===404){location.replace("/")}throw new Error(r.status===409?"Yêu cầu đã thay đổi. Hãy tải lại trang.":"Chưa thực hiện được. Hãy thử lại.")}return r.json()}function paint(s){state=s.status;error.textContent="";if(state==="pending"){message.textContent="Đang chờ xác nhận.";code.hidden=false;code.textContent="Mã "+(s.code||"");form.hidden=true;registerButton.hidden=true;if(!timer)timer=setInterval(()=>refresh().catch(()=>{}),5000)}else if(state==="approved"){message.textContent="Đã được xác nhận.";code.hidden=true;form.hidden=true;registerButton.hidden=false;if(timer){clearInterval(timer);timer=null}}else if(state==="rejected"){message.textContent="Không thể tiếp tục.";form.hidden=true;registerButton.hidden=true}else if(state==="expired"){message.textContent="Liên kết đã hết hạn.";form.hidden=true;registerButton.hidden=true}else if(state==="completed"){message.textContent="Đã hoàn tất.";form.hidden=true;registerButton.hidden=true}else{message.textContent="Tiếp tục trên máy này."}}async function refresh(){paint(await call("/enrollment/status"))}form.addEventListener("submit",async e=>{e.preventDefault();error.textContent="";try{paint(await call("/enrollment",{invitation:invite,device_name:nameInput.value.trim()}));history.replaceState(null,"","/device-enrollment")}catch(x){error.textContent=x.message}});function dec(v){v=v.replace(/-/g,"+").replace(/_/g,"/");while(v.length%4)v+="=";return Uint8Array.from(atob(v),c=>c.charCodeAt(0))}function enc(v){return btoa(String.fromCharCode(...new Uint8Array(v))).replace(/\+/g,"-").replace(/\//g,"_").replace(/=+$/g,"")}registerButton.addEventListener("click",async()=>{registerButton.disabled=true;error.textContent="";try{if(!window.PublicKeyCredential||!navigator.credentials)throw new Error("Máy này chưa hỗ trợ xác thực passkey.");const data=await call("/enrollment/options"),o=data.options;o.challenge=dec(o.challenge);o.user.id=dec(o.user.id);if(o.excludeCredentials)o.excludeCredentials=o.excludeCredentials.map(c=>({...c,id:dec(c.id)}));const c=await navigator.credentials.create({publicKey:o});if(!c)throw new Error("Chưa xác thực được trên máy này.");const r=c.response;const credential={id:c.id,rawId:enc(c.rawId),type:c.type,response:{clientDataJSON:enc(r.clientDataJSON),attestationObject:enc(r.attestationObject),transports:r.getTransports?r.getTransports():[]},clientExtensionResults:c.getClientExtensionResults(),authenticatorAttachment:c.authenticatorAttachment};await call("/enrollment/passkey",{name:"Passkey thành viên",credential});location.replace("/")}catch(x){error.textContent=x.message||"Chưa xác thực được trên máy này. Hãy thử lại.";registerButton.disabled=false}});if(!invite){form.hidden=true;void refresh().catch(x=>error.textContent=x.message)}';
    }

    private function ownerScript(): string
    {
        return 'const select=document.querySelector("#member"),issue=document.querySelector("#issue"),toggle=document.querySelector("#open"),gate=document.querySelector("#gate-status"),error=document.querySelector("#error"),message=document.querySelector("#message"),result=document.querySelector("#result"),url=document.querySelector("#url"),requests=document.querySelector("#requests");function csrf(){const c=document.cookie.split("; ").find(x=>x.startsWith("XSRF-TOKEN="));return c?decodeURIComponent(c.slice(11)):""}async function api(path,method="GET",body){const h={Accept:"application/json"};if(body){h["Content-Type"]="application/json";h["X-XSRF-TOKEN"]=csrf()}const r=await fetch(path,{method,credentials:"same-origin",cache:"no-store",headers:h,body:body?JSON.stringify(body):undefined});const j=await r.json().catch(()=>({}));if(!r.ok)throw new Error(j.message||"Chưa thực hiện được.");return j}function update(){gate.textContent=toggle.checked?"Đang mở":"Đang đóng";issue.disabled=!toggle.checked||!select.value;document.querySelector("#clean-all").disabled=document.querySelector("#clean-old").disabled=!select.value}async function refreshRequests(){const [en,dev]=await Promise.all([api("/api/enrollment"),api("/api/devices")]);requests.replaceChildren();for(const x of en.data){const row=document.createElement("article");row.className="request";const title=document.createElement("strong");title.textContent=x.name+" · "+x.phone;const detail=document.createElement("p");detail.textContent=x.device_name+" · Mã xác nhận "+x.confirmation_code+(x.status==="approved"?" · Đã duyệt, chờ tạo Face ID":"");row.append(title,detail);if(x.status==="pending"){const active=dev.data.find(d=>d.user_id===x.user_id&&d.status==="ACTIVE");const approve=document.createElement("button");approve.textContent="Duyệt máy";approve.addEventListener("click",async()=>{if(!confirm("Đã đối chiếu mã với nhân viên đang cầm máy? Máy cũ chỉ bị thu hồi sau khi Face ID mới được tạo."))return;approve.disabled=true;try{await api("/api/enrollment/"+x.id+"/approve","POST",{identity:"existing",user_id:x.user_id,expected_device_id:active?active.id:null});await refreshRequests()}catch(e){error.textContent=e.message;approve.disabled=false}});const reject=document.createElement("button");reject.textContent="Từ chối";reject.addEventListener("click",async()=>{reject.disabled=true;try{await api("/api/enrollment/"+x.id+"/reject","POST",{});await refreshRequests()}catch(e){error.textContent=e.message;reject.disabled=false}});row.append(approve,reject)}requests.append(row)}if(!en.data.length)requests.textContent="Không có yêu cầu."}async function load(){try{const [u,a]=await Promise.all([api("/api/users"),api("/api/admission")]);toggle.checked=!!a.open;select.innerHTML="<option value=\"\">Chọn thành viên</option>";for(const x of u.data){const role=u.roles.find(y=>y.id===x.role_id);if(!x.is_active||!x.phone||role&&role.key==="OWNER")continue;const o=document.createElement("option");o.value=x.id;o.textContent=x.name+" · "+x.phone;select.append(o)}update();await refreshRequests()}catch(e){error.textContent=e.message}}toggle.addEventListener("change",async()=>{toggle.disabled=true;error.textContent="";try{await api("/api/admission","PATCH",{open:toggle.checked});update()}catch(e){toggle.checked=!toggle.checked;error.textContent=e.message}finally{toggle.disabled=false}});let expiryTimer;
function clearInvite(){clearTimeout(expiryTimer);result.hidden=true;url.value="";message.textContent=""}
function showInvite(x,person){
 url.value=x.url;
 const canvas=document.querySelector("#invite-qr");
 canvas.hidden=true;
 document.querySelector("#recipient").textContent="Mời "+person;
 try{
  const qr=new EnrollmentQR(-1,0);qr.addData(x.url);qr.make();
  const count=qr.getModuleCount(),unit=6;
  canvas.width=canvas.height=(count+8)*unit;
  const ctx=canvas.getContext("2d");ctx.fillStyle="#fff";ctx.fillRect(0,0,canvas.width,canvas.height);
  ctx.fillStyle="#000";
  for(let row=0;row<count;row++)for(let col=0;col<count;col++)if(qr.isDark(row,col))ctx.fillRect((col+4)*unit,(row+4)*unit,unit,unit);
  canvas.hidden=false;
 }catch{canvas.hidden=true}
 document.querySelector("#share").hidden=!navigator.share;
 document.querySelector("#expiry").textContent="Hết hạn lúc "+new Date(x.expires_at).toLocaleTimeString("vi-VN",{hour:"2-digit",minute:"2-digit"});
 result.hidden=false;
 message.textContent=canvas.hidden?"Chia sẻ liên kết với người đăng ký.":"Mở Camera trên iPhone cần cấp máy và quét mã này.";
 expiryTimer=setTimeout(()=>{clearInvite();message.textContent="Mã mời đã hết hạn."},Math.max(0,Date.parse(x.expires_at)-Date.now()));
}
select.addEventListener("change",()=>{clearInvite();update()});
document.querySelector("#share").onclick=async()=>{try{await navigator.share({title:"Tăng tốc",url:url.value})}catch(e){if(e.name!=="AbortError")error.textContent="Hãy dùng nút Sao chép."}};
issue.addEventListener("click",async()=>{const id=select.value,person=select.selectedOptions[0].textContent;clearInvite();issue.disabled=true;select.disabled=true;error.textContent="";try{const x=await api("/api/device-enrollment-invitations","POST",{user_id:Number(id)});showInvite(x,person)}catch(e){error.textContent=e.message}finally{select.disabled=false;update()}});document.querySelector("#copy").addEventListener("click",async()=>{try{await navigator.clipboard.writeText(url.value);message.textContent="Đã sao chép liên kết."}catch{url.focus();url.select();message.textContent="Hãy sao chép liên kết đang chọn."}});document.querySelector("#refresh").addEventListener("click",()=>refreshRequests().catch(e=>error.textContent=e.message));async function clean(mode){
 const id=select.value;
 if(!id)return;
 const member=select.selectedOptions[0].textContent;
 const action=mode==="all"?"Xóa tất cả máy, mã khóa, phiên đăng nhập và hủy lời mời cũ của ":"Xóa các máy đã thu hồi của ";
 if(!confirm(action+member+"?"))return;
 const buttons=[...document.querySelectorAll("#clean-all,#clean-old")];
 buttons.forEach(b=>b.disabled=true);
 try{const data=await api("/api/member-devices/"+id+"/cleanup","POST",{mode});result.hidden=true;error.textContent="";message.textContent="Đã xóa "+data.devices+" máy của "+member+".";await refreshRequests()}
 catch(e){error.textContent=e.message}
 finally{buttons.forEach(b=>b.disabled=false);update()}
}
document.querySelector("#clean-old").onclick=()=>clean("revoked");
document.querySelector("#clean-all").onclick=()=>clean("all");
void load();';
    }
}
