(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-cuti-multicheck]').forEach(function (dropdown) {
            var search = dropdown.querySelector('[data-cuti-option-search]');
            var options = Array.from(dropdown.querySelectorAll('[data-cuti-option]'));
            var summary = dropdown.querySelector('[data-cuti-selection-label]');
            var empty = dropdown.querySelector('[data-cuti-no-options]');
            function update() {
                var term = search.value.trim().toLocaleLowerCase('id');
                var selected = 0, visible = 0;
                options.forEach(function (option) {
                    option.hidden = !option.textContent.toLocaleLowerCase('id').includes(term);
                    if (!option.hidden) { visible++; }
                    if (option.querySelector('input').checked) { selected++; }
                });
                empty.hidden = visible !== 0;
                summary.textContent = selected === 0 ? 'Belum ada bangsal dipilih' :
                    (selected === options.length ? 'Semua bangsal (' + selected + ')' : selected + ' bangsal dipilih');
                dropdown.querySelector('[data-cuti-check-visible]').textContent = term ? 'Pilih semua hasil' : 'Pilih semua';
                dropdown.querySelector('[data-cuti-clear-visible]').textContent = term ? 'Bersihkan hasil' : 'Bersihkan pilihan';
            }
            search.addEventListener('input', update);
            options.forEach(function (option) { option.querySelector('input').addEventListener('change', update); });
            ['check', 'clear'].forEach(function (action) {
                dropdown.querySelector('[data-cuti-' + action + '-visible]').addEventListener('click', function () {
                    options.forEach(function (option) {
                        if (!option.hidden) { option.querySelector('input').checked = action === 'check'; }
                    });
                    update();
                });
            });
            dropdown.addEventListener('toggle', function () { if (dropdown.open) { search.focus(); } });
            dropdown.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { dropdown.open = false; dropdown.querySelector('summary').focus(); }
                if (event.key === 'Enter' && event.target === search) { event.preventDefault(); }
            });
            document.addEventListener('click', function (event) { if (!dropdown.contains(event.target)) { dropdown.open = false; } });
            update();
        });
    });
    document.addEventListener('DOMContentLoaded', function () {
        var form = document.querySelector('form[data-cuti-master-mode]');
        if (!form || !window.jQuery) { return; }
        var $ = window.jQuery;
        var account = form.querySelector('[name=id_user_aptd]');
        var employee = form.querySelector('[name=nik_pegawai]');
        var jabatan = form.querySelector('[name=jabatan_label]');
        var status = form.querySelector('[name=is_aktif]');
        var message = document.getElementById('cuti-autofill-message');
        if ($.fn.select2) {
            $(form).find('.cuti-searchable').each(function () {
                $(this).select2({ width: '100%', placeholder: this.dataset.placeholder,
                    allowClear: true, minimumResultsForSearch: 0,
                    language: { noResults: function () { return 'Tidak ada hasil yang cocok'; }, searching: function () { return 'Mencari...'; } }
                }).on('select2:open', function () {
                    var input = document.querySelector('.select2-container--open .select2-search__field');
                    if (input) { input.setAttribute('aria-label', this.dataset.placeholder); input.focus(); }
                });
            });
        }
        if (form.dataset.cutiMasterMode !== 'create') { return; }
        function explain(text, warning) {
            message.textContent = text;
            message.classList.toggle('text-warning', warning);
            message.classList.toggle('text-muted', !warning);
        }
        $(employee).on('change.cutiMaster', function () {
            var option = employee.options[employee.selectedIndex];
            jabatan.value = option ? (option.dataset.jabatan || '') : '';
            if (employee.value) {
                status.value = '1';
                explain('Pegawai dipilih. Periksa jabatan dan status sebelum menyimpan.', false);
            }
        });
        $(account).on('change.cutiMaster', function () {
            var option = account.options[account.selectedIndex];
            var nik = option ? option.dataset.employeeNik : '';
            var active = option && option.dataset.employeeStatus === 'AKTIF';
            var found = active && Array.from(employee.options).some(function (item) { return item.value === nik; });
            $(employee).val(found ? nik : '').trigger('change');
            status.value = '1';
            if (!account.value) {
                explain('Pilih akun untuk mengisi data pegawai otomatis.', false);
            } else if (found) {
                explain('Data pegawai AKTIF dan jabatan terisi otomatis. Pilihan pegawai tetap dapat dikoreksi.', false);
            } else {
                explain(nik ? 'Pegawai dari akun ini tidak berstatus AKTIF. Pilih pegawai AKTIF secara manual.' :
                    'Username akun belum cocok dengan NIK pegawai. Pilih pegawai AKTIF secara manual.', true);
            }
        });
    });
    document.querySelectorAll('[data-cuti-select-all]').forEach(function (control) {
        control.addEventListener('change', function () {
            control.closest('form').querySelectorAll('input[name="selected_niks[]"]:not(:disabled)').forEach(function (box) { box.checked = control.checked; });
        });
    });
    document.querySelectorAll('form[data-cuti-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.cutiSubmitting === '1') { event.preventDefault(); return; }
            if (form.querySelector('input[name="selected_niks[]"]') && !form.querySelector('input[name="selected_niks[]"]:checked')) {
                event.preventDefault(); window.alert('Pilih minimal satu pegawai.'); return;
            }
            if (!window.confirm(form.dataset.cutiConfirm)) { event.preventDefault(); return; }
            form.dataset.cutiSubmitting = '1';
        });
    });
}());
