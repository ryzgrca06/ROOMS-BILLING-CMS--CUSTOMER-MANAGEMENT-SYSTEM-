function qs(sel){ return document.querySelector(sel); }

function validatePaymentForm(){
  const amount = Number(qs('#amount')?.value || '0');
  if (Number.isNaN(amount) || amount <= 0){
    alert('Please enter a valid payment amount.');
    return false;
  }
  return true;
}

// General reset helpers (optional safety)
function resetGuestForm(){
  const form = qs('#guestForm');
  if (!form) return;
  form.reset();
  const roomSelect = qs('#room_id');
  if (roomSelect) roomSelect.value = '';
}

(function(){
  // Lightweight UX: focus first invalid field on submit for forms with onsubmit handlers
  document.addEventListener('submit', function(e){
    const form = e.target;
    if (!form || !(form instanceof HTMLFormElement)) return;

    // Native validation
    if (!form.checkValidity()){
      e.preventDefault();
      const firstInvalid = form.querySelector(':invalid');
      if (firstInvalid) firstInvalid.focus();
    }
  });

  // Auto-hide/cleanup for alerts could be added here
})();
