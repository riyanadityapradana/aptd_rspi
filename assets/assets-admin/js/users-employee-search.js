(function () {
    'use strict';

    const field = document.getElementById('createEmployeeField');
    if (!field) { return; }

    const form = field.closest('form');
    const name = document.getElementById('createNama');
    const list = document.getElementById('createEmployeeOptions');
    const status = document.getElementById('createEmployeeStatus');
    let timer;
    let request;
    let employees = [];
    let highlighted = -1;

    function clearSearch() {
        clearTimeout(timer);
        if (request) {
            request.abort();
            request = null;
        }
        employees = [];
        highlighted = -1;
        list.replaceChildren();
        list.hidden = true;
        status.textContent = '';
        name.setAttribute('aria-expanded', 'false');
        name.removeAttribute('aria-activedescendant');
    }

    function selectEmployee(index) {
        const employee = employees[index];
        name.value = employee.nama;
        form.elements.username.value = employee.nik;
        form.elements.password.value = employee.nik;
        form.elements.jabatan.value = employee.jbtn;
        clearSearch();
        if (employee.nik.length < form.elements.username.minLength) {
            status.textContent = 'Sesuaikan username dan password sesuai batas minimal sebelum menyimpan.';
        } else if (employee.nik.length < form.elements.password.minLength) {
            status.textContent = 'NIK ini lebih pendek dari 6 karakter. Isi password minimal 6 karakter.';
        }
        name.focus();
    }

    function showEmployees(results) {
        employees = results;
        if (!employees.length) {
            status.textContent = 'Tidak ada pegawai aktif yang cocok.';
            return;
        }
        status.textContent = '';
        employees.forEach((employee, index) => {
            const option = document.createElement('li');
            option.id = 'createEmployeeOption-' + index;
            option.dataset.index = String(index);
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            const fullName = document.createElement('strong');
            fullName.textContent = employee.nama;
            const detail = document.createElement('small');
            detail.textContent = [employee.nik, employee.jbtn].filter(Boolean).join(' · ');
            option.append(fullName, detail);
            list.appendChild(option);
        });
        list.hidden = false;
        name.setAttribute('aria-expanded', 'true');
    }

    async function search(term) {
        const controller = new AbortController();
        request = controller;
        try {
            const response = await fetch(field.dataset.searchUrl, {
                method: 'POST',
                body: new URLSearchParams({q: term, csrf_token: form.elements.csrf_token.value}),
                signal: controller.signal,
            });
            if (!response.ok) { throw new Error('Employee request failed'); }
            const result = await response.json();
            if (!controller.signal.aborted && name.value.trim() === term) {
                showEmployees(result.employees);
            }
        } catch (error) {
            if (!controller.signal.aborted) {
                status.textContent = 'Pencarian pegawai gagal. Coba ketik ulang.';
            }
        } finally {
            if (request === controller) { request = null; }
        }
    }

    name.addEventListener('input', () => {
        clearSearch();
        const term = name.value.trim();
        const length = Array.from(term).length;
        if (length < 3 || length > 50) { return; }
        status.textContent = 'Mencari pegawai…';
        timer = setTimeout(() => search(term), 250);
    });

    name.addEventListener('keydown', event => {
        if (event.key === 'Tab') { clearSearch(); return; }
        if (list.hidden) { return; }
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            clearSearch();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            const count = list.children.length;
            if (highlighted >= 0) {
                list.children[highlighted].setAttribute('aria-selected', 'false');
            }
            highlighted = highlighted < 0 ? (step > 0 ? 0 : count - 1) : (highlighted + step + count) % count;
            const option = list.children[highlighted];
            option.setAttribute('aria-selected', 'true');
            name.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({block: 'nearest'});
        } else if (event.key === 'Enter' && highlighted >= 0) {
            event.preventDefault();
            selectEmployee(highlighted);
        }
    });

    list.addEventListener('mousedown', event => event.preventDefault());
    list.addEventListener('click', event => {
        const option = event.target.closest('[role="option"]');
        if (option) { selectEmployee(Number(option.dataset.index)); }
    });
    document.addEventListener('click', event => {
        if (!event.composedPath().includes(field)) { clearSearch(); }
    });
    form.addEventListener('reset', clearSearch);
})();
