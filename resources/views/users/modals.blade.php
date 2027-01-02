<div class="modal fade modal-ios" id="userModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title w-100 text-center" id="modalTitle">Tambah User Baru</h6>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <form id="userForm" method="POST">
                @csrf
                <div id="methodPlaceholder"></div>

                <div class="modal-body">
                    <div class="form-card">
                        <label class="field-label">Nama</label>
                        <input type="text" name="name" id="in_name" class="form-control" placeholder="Masukkan nama" required>

                        <div class="mt-3">
                            <label class="field-label">Email</label>
                            <input type="email" name="email" id="in_email" class="form-control"
                                placeholder="email@contoh.com" required>
                        </div>

                        <div class="mt-3">
                            <label class="field-label">Telepon</label>
                            <input type="text" name="phone" id="in_phone" class="form-control" placeholder="08xxxx">
                        </div>

                        <div class="mt-3">
                            <label class="field-label">Role</label>
                            <select name="role_id" id="user_role" class="form-select" required>
                                <option value="">- Pilih Role -</option>
                                @foreach ($roles as $role)
                                    <option value="{{ $role->id }}">{{ $role->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mt-3">
                            <label class="field-label" for="in_password">Kata Sandi</label>
                            <div class="scan-box">
                                <input type="password" name="password" id="in_password" class="form-control"
                                    placeholder="Min. 8 karakter" autocomplete="new-password">
                                <button type="button" class="btn btn-ios-secondary js-toggle-pwd" data-target="#in_password" aria-label="Tampilkan atau sembunyikan kata sandi">
                                    <i class="fa-solid fa-eye-slash" aria-hidden="true"></i>
                                </button>
                            </div>
                            <span class="field-hint">Biarkan kosong jika tidak ingin mengubah password.</span>
                        </div>

                        <div class="mt-3">
                            <label class="field-label" for="in_password_confirmation">Ulangi Kata Sandi</label>
                            <div class="scan-box">
                                <input type="password" name="password_confirmation" id="in_password_confirmation"
                                    class="form-control" placeholder="Ulangi kata sandi" autocomplete="new-password">
                                <button type="button" class="btn btn-ios-secondary js-toggle-pwd"
                                    data-target="#in_password_confirmation" aria-label="Tampilkan atau sembunyikan konfirmasi kata sandi">
                                    <i class="fa-solid fa-eye-slash" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-ios-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-ios-pink-shadow">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('js')
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        $(document).ready(function() {
            $(document).off('click', '.js-toggle-pwd').on('click', '.js-toggle-pwd', function(e) {
                e.preventDefault();
                const targetSelector = $(this).data('target');
                const inputField = $(targetSelector);
                const icon = $(this).find('i');

                if (inputField.attr('type') === 'password') {
                    inputField.attr('type', 'text');
                    icon.removeClass('fa-eye-slash').addClass('fa-eye');
                } else {
                    inputField.attr('type', 'password');
                    icon.removeClass('fa-eye').addClass('fa-eye-slash');
                }
            });

            $('#userForm').on('submit', function(e) {
                const pass = $('#in_password').val();
                const conf = $('#in_password_confirmation').val();

                if (pass !== "" && pass !== conf) {
                    e.preventDefault();
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Password Salah',
                        text: 'Konfirmasi password tidak cocok!',
                        confirmButtonText: 'Perbaiki'
                    });
                    return;
                }

                showLoadingIos('Menyimpan user...');
            });
        });
    </script>
@endpush
