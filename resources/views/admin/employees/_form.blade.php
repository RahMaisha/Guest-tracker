<div class="card">
  <div class="card-body">
    <div class="form-grid">

      <div class="form-group col-span-2">
        <label class="form-label">Full Name <span class="req">*</span></label>
        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
               value="{{ old('name', $employee->name ?? '') }}" placeholder="e.g. Alex Carter"/>
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>

      <div class="form-group">
        <label class="form-label">Designation</label>
        <input type="text" name="designation" class="form-control"
               value="{{ old('designation', $employee->designation ?? '') }}" placeholder="e.g. Managing Director"/>
        <div class="form-hint">Update this when someone is promoted or re-titled.</div>
      </div>

      <div class="form-group">
        <label class="form-label">Department / Company</label>
        <input type="text" name="department" class="form-control" list="dept-opts"
               value="{{ old('department', $employee->department ?? '') }}" placeholder="Select or type…"/>
        <datalist id="dept-opts">
          @foreach(config('guestcrm.organizations') as $d)<option value="{{ $d }}"/>@endforeach
        </datalist>
      </div>

      <div class="form-group">
        <label class="form-label">Email <span class="form-hint">(optional)</span></label>
        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
               value="{{ old('email', $employee->email ?? '') }}"/>
        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>

      <div class="form-group">
        <label class="form-label">Phone <span class="form-hint">(optional)</span></label>
        <input type="tel" name="phone" class="form-control"
               value="{{ old('phone', $employee->phone ?? '') }}"/>
      </div>

      {{-- Without a login attached, "Receives visit requests" cannot work:
           the stakeholder queue and the approve/reject guard both find the
           person by this column. --}}
      <div class="form-group col-span-2">
        <label class="form-label">Login Account <span class="form-hint">(optional)</span></label>
        <select name="user_id" class="form-control">
          <option value="">No login — cannot receive visit requests</option>
          @foreach($users as $u)
            <option value="{{ $u->id }}"
              {{ (string) old('user_id', $employee->user_id ?? '') === (string) $u->id ? 'selected' : '' }}>
              {{ $u->name }} — {{ $u->email }}
            </option>
          @endforeach
        </select>
        @error('user_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-hint">
          Links this person to the account they sign in with, so their guest
          queue reaches them. Required for anyone who receives visit requests.
          Accounts already linked to another staff member are not listed.
        </div>
      </div>

      <div class="form-group col-span-2">
        <label class="opt-row">
          <input type="hidden" name="is_stakeholder" value="0">
          <input type="checkbox" name="is_stakeholder" value="1"
                 {{ old('is_stakeholder', $employee->is_stakeholder ?? false) ? 'checked' : '' }}/>
          <span>
            <strong>Receives visit requests</strong>
            <span class="opt-sub">Guests arriving for this person go to their dashboard to accept or reject. For CEO / VC / MD. Needs a login account above.</span>
          </span>
        </label>
      </div>

      <div class="form-group col-span-2">
        <label class="opt-row">
          <input type="hidden" name="is_active" value="0">
          <input type="checkbox" name="is_active" value="1"
                 {{ old('is_active', $employee->is_active ?? true) ? 'checked' : '' }}/>
          <span>
            <strong>Currently employed</strong>
            <span class="opt-sub">Uncheck when someone leaves. Their past visits stay on record; they just stop appearing in the front desk's picker.</span>
          </span>
        </label>
      </div>

    </div>
  </div>
</div>

