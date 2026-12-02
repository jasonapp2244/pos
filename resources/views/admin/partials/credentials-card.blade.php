{{-- One-time login details after creating a user or resetting a password. $c = session('credentials') --}}
@php($brandName = \App\Models\Setting::branding()['brand_name'])
@php($message = "Hi {$c['name']}, here are your login details for the {$brandName} earnings portal:\n\nYour private link: {$c['link']}\nEmail: {$c['email']}\nPassword: {$c['password']}\n\nOpen the link, sign in, and change your password from the menu after your first login. Please don't share this link.")
<div class="card cred-card mb-3" data-credentials>
  <div class="card-header">
    <h2 class="card-title"><i class="ti ti-id-badge-2 text-brand"></i>{{ $c['reason'] === 'created' ? 'Login details ready to share' : 'New password ready to share' }}</h2>
    <span class="badge-soft warning"><i class="ti ti-eye-off"></i>Shown only once</span>
  </div>
  <div class="card-body">
    <p class="small text-body-secondary mb-2">Send these to {{ $c['name'] }} now. For security the password is not stored in readable form, so it can't be shown again. You can always set a new one.</p>
    <div class="cred-row"><span>Private link</span><span class="val" data-cred="link">{{ $c['link'] }}</span><button type="button" class="btn btn-sm btn-light" data-copy="{{ $c['link'] }}" aria-label="Copy link"><i class="ti ti-copy"></i></button></div>
    <div class="cred-row"><span>Email</span><span class="val" data-cred="email">{{ $c['email'] }}</span><button type="button" class="btn btn-sm btn-light" data-copy="{{ $c['email'] }}" aria-label="Copy email"><i class="ti ti-copy"></i></button></div>
    <div class="cred-row"><span>Password</span><span class="val" data-cred="password">{{ $c['password'] }}</span><button type="button" class="btn btn-sm btn-light" data-copy="{{ $c['password'] }}" aria-label="Copy password"><i class="ti ti-copy"></i></button></div>
    <div class="d-flex flex-wrap gap-2 mt-3">
      <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-1" data-copy="{{ $message }}" data-copy-label="Copied, paste it anywhere"><i class="ti ti-clipboard-copy"></i>Copy all as a message</button>
      <a class="btn btn-light d-inline-flex align-items-center gap-1" href="https://wa.me/?text={{ rawurlencode($message) }}" target="_blank" rel="noopener noreferrer"><i class="ti ti-brand-whatsapp text-success"></i>Send on WhatsApp</a>
      <a class="btn btn-light d-inline-flex align-items-center gap-1" href="mailto:{{ rawurlencode($c['email']) }}?subject={{ rawurlencode($brandName.' portal login') }}&amp;body={{ rawurlencode($message) }}"><i class="ti ti-mail text-info"></i>Send by email</a>
    </div>
  </div>
</div>
