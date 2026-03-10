/* local/sub_plan_apymsa/app.js */
(function () {
  function qs(sel, root) { return (root || document).querySelector(sel); }
  function qsa(sel, root) { return Array.from((root || document).querySelectorAll(sel)); }

  const choicesMap = new WeakMap();

  function getChoices(sel) {
    return choicesMap.get(sel) || null;
  }

  function setSingleValue(sel, value) {
    if (!sel) return;
    const v = value == null ? '' : String(value);
    sel.value = v;

    const inst = getChoices(sel);
    if (inst) {
      inst.removeActiveItems();
      if (v !== '') {
        inst.setChoiceByValue(v);
      }
    }
  }

  function setMultiValues(sel, values) {
    if (!sel) return;

    const vals = (values || []).map(v => String(v));
    qsa('option', sel).forEach(opt => {
      opt.selected = vals.includes(String(opt.value));
    });

    const inst = getChoices(sel);
    if (inst) {
      inst.removeActiveItems();
      vals.forEach(v => inst.setChoiceByValue(v));
    }
  }

  function openModal(which) {
    const el = qs('#subplan-modal-' + which);
    if (!el) return;
    el.setAttribute('aria-hidden', 'false');
    el.classList.add('is-open');
    document.body.classList.add('subplan-modal-open');
  }

  function closeModal(which) {
    const el = qs('#subplan-modal-' + which);
    if (!el) return;
    el.setAttribute('aria-hidden', 'true');
    el.classList.remove('is-open');

    if (qsa('.subplan-modal.is-open').length === 0) {
      document.body.classList.remove('subplan-modal-open');
    }
  }

  function initChoices() {
    qsa('select.subplan-select').forEach(function (sel) {
      if (sel.dataset.choicesReady) return;

      const inst = new Choices(sel, {
        searchEnabled: true,
        itemSelectText: '',
        shouldSort: false,
        allowHTML: false
      });

      choicesMap.set(sel, inst);
      sel.dataset.choicesReady = '1';
    });

    qsa('select.subplan-multiselect').forEach(function (sel) {
      if (sel.dataset.choicesReady) return;

      const inst = new Choices(sel, {
        removeItemButton: true,
        searchEnabled: true,
        itemSelectText: '',
        shouldSort: false,
        allowHTML: false
      });

      choicesMap.set(sel, inst);
      sel.dataset.choicesReady = '1';
    });
  }

  function initDatatable() {
    if (!window.jQuery || !jQuery.fn || !jQuery.fn.DataTable) return;
    if (!qs('#subplan-table')) return;

    jQuery(function () {
      if (jQuery.fn.dataTable.isDataTable('#subplan-table')) return;

      jQuery('#subplan-table').DataTable({
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        order: [[1, 'asc'], [2, 'asc'], [3, 'asc'], [4, 'asc']],
        language: {
          lengthMenu: "Mostrar _MENU_ registros por página",
          zeroRecords: "No se encontraron resultados",
          info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
          infoEmpty: "No hay registros disponibles",
          infoFiltered: "(filtrado de _MAX_ registros totales)",
          search: "Buscar:",
          paginate: {
            first: "Primero",
            last: "Último",
            next: "Siguiente",
            previous: "Anterior"
          }
        }
      });
    });
  }

  function resetCreateForm() {
    const form = qs('#subplan-create-form');
    if (!form) return;

    form.reset();
    setSingleValue(qs('#subplan-create-puesto'), '');
    setSingleValue(qs('#subplan-create-dia'), '1');
    setMultiValues(qs('#subplan-create-courseids'), []);

    const semana = qs('#subplan-create-semana');
    const orden = qs('#subplan-create-orden');

    if (semana) semana.value = '1';
    if (orden) orden.value = '0';
  }

  function bindModalOpeners() {
    qsa('[data-subplan-open]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const which = btn.getAttribute('data-subplan-open');

        if (which === 'create') {
          resetCreateForm();
        }

        if (which === 'deleteplan') {
          setSingleValue(qs('#subplan-deleteplan-puesto'), '');
          const form = qs('#subplan-deleteplan-form');
          if (form) form.dataset.confirmed = '0';
        }

        openModal(which);
      });
    });

    qsa('[data-subplan-close]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        closeModal(btn.getAttribute('data-subplan-close'));
      });
    });

    document.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Escape') return;

      qsa('.subplan-modal.is-open').forEach(function (modal) {
        const id = modal.id.replace('subplan-modal-', '');
        closeModal(id);
      });
    });
  }

  function bindEditActions() {
    qsa('[data-subplan-edit="1"]').forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();

        const id = a.getAttribute('data-id') || '0';
        const puesto = a.getAttribute('data-puesto') || '';
        const semana = a.getAttribute('data-semana') || '1';
        const dia = a.getAttribute('data-dia') || '1';
        const orden = a.getAttribute('data-orden') || '0';
        const courseid = a.getAttribute('data-courseid') || '';

        const idel = qs('#subplan-edit-id');
        const semanael = qs('#subplan-edit-semana');
        const ordenel = qs('#subplan-edit-orden');

        if (idel) idel.value = id;
        if (semanael) semanael.value = semana;
        if (ordenel) ordenel.value = orden;

        setSingleValue(qs('#subplan-edit-puesto'), puesto);
        setSingleValue(qs('#subplan-edit-dia'), dia);
        setSingleValue(qs('#subplan-edit-courseid'), courseid);

        openModal('edit');
      });
    });
  }

  function bindDeleteRowActions() {
    qsa('[data-subplan-delete="1"]').forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        const url = a.getAttribute('href');

        Swal.fire({
          title: '¿Eliminar registro?',
          text: 'El curso será retirado del plan.',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Sí, eliminar',
          cancelButtonText: 'Cancelar'
        }).then(function (r) {
          if (r.isConfirmed) {
            window.location.href = url;
          }
        });
      });
    });
  }

  function bindDeletePlanForm() {
    const form = qs('#subplan-deleteplan-form');
    const puestoSel = qs('#subplan-deleteplan-puesto');

    if (!form || !puestoSel) return;

    form.addEventListener('submit', function (e) {
      if (form.dataset.confirmed === '1') return;

      e.preventDefault();

      const puesto = (puestoSel.value || '').trim();
      if (!puesto) {
        Swal.fire({
          icon: 'warning',
          title: 'Selecciona un puesto',
          text: 'Debes seleccionar un puesto para eliminar su plan.',
          confirmButtonText: 'Aceptar'
        });
        return;
      }

      closeModal('deleteplan');

      Swal.fire({
        title: '¿Eliminar plan completo?',
        text: 'Se eliminarán todos los cursos del puesto seleccionado.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
      }).then(function (r) {
        if (!r.isConfirmed) {
          openModal('deleteplan');
          return;
        }

        form.dataset.confirmed = '1';
        form.submit();
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initChoices();
    initDatatable();
    bindModalOpeners();
    bindEditActions();
    bindDeleteRowActions();
    bindDeletePlanForm();
  });
})();