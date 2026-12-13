// Listen on the document so live Shop results and new cart rows work too.
const cart = document.querySelector('#cart-contents');
const toast = document.querySelector('#cart-toast');
let toastTimer;
let quantityTimer;
const pendingAdds = [];

// Without JavaScript the number input and the Save button still work.
function showQuantityButtons() {
    if (!cart) return;
    for (const button of cart.querySelectorAll('[data-step]')) {
        button.hidden = false;
    }
}
showQuantityButtons();

function cartMessage(message, ok) {
    toast.querySelector('.toast-body').textContent = message;
    toast.classList.toggle('cart-error', !ok);
    clearTimeout(toastTimer);
    toast.classList.add('show');
    toastTimer = setTimeout(function () {
        toast.classList.remove('show');
    }, 3200);
}

function cartPending(pending) {
    const checkout = document.querySelector('#checkout-link');
    checkout?.classList.toggle('disabled', pending);
    checkout?.toggleAttribute('inert', pending);
}

async function postCart(url, data) {
    const response = await fetch(url, {
        method: 'POST',
        body: data,
        headers: { Accept: 'application/json' }
    });
    if (!response.ok) throw new Error();
    const result = await response.json();
    document.querySelector('#cart-count').textContent = result.count;
    return result;
}

// Keep each click, even if the first request is still running or Shop replaces the cards.
async function addToCart(form) {
    // The hidden input named "action" hides form.action.
    pendingAdds.push({
        url: form.getAttribute('action'),
        data: new FormData(form),
        form: form
    });
    form.setAttribute('aria-busy', 'true');
    if (pendingAdds.length > 1) return; // The running loop will send this click.

    while (pendingAdds.length > 0) {
        const next = pendingAdds[0];
        try {
            const result = await postCart(next.url, next.data);
            cartMessage(result.message, result.ok);
        } catch {
            cartMessage('Could not confirm the change. Reload to check your cart.', false);
        }
        next.form.removeAttribute('aria-busy');
        pendingAdds.shift();
    }
}

function replaceCart(html, focusId) {
    const couponCode = cart.querySelector('#coupon-code')?.value;
    cart.innerHTML = html;
    showQuantityButtons();

    // Restore the draft and focus only if the controls still exist.
    const coupon = cart.querySelector('#coupon-code');
    if (coupon && couponCode) coupon.value = couponCode;
    if (focusId) document.getElementById(focusId)?.focus({ preventScroll: true });
}

async function saveCart(form = null) {
    clearTimeout(quantityTimer);
    const action = form ? form.elements.action.value : 'update';
    // Removing a product replaces any pending quantity change for that row.
    const removeId = action === 'remove' ? form.elements.product_id.value : null;
    const changes = [];
    let error = '';

    // Check every edited row before replacing the cart, even when the last edit is invalid.
    for (const input of cart.querySelectorAll('[name="quantity"]')) {
        if (input.value === input.defaultValue) continue;
        if (input.form.elements.product_id.value === removeId) continue;
        if (!input.validity.valid || !/^\d+$/.test(input.value)) {
            input.value = input.defaultValue;
            error = 'Enter a whole quantity from 0 to ' + input.max + '.';
        } else {
            changes.push(new FormData(input.form));
        }
    }
    // Quantity forms were collected above. Remove and coupon actions go last.
    if (action !== 'update') changes.push(new FormData(form));
    if (changes.length === 0) {
        if (error) cartMessage(error, false);
        cartPending(false);
        return;
    }

    const focusId = cart.querySelector(':focus')?.id;
    let result;
    cart.inert = true;
    cart.setAttribute('aria-busy', 'true');
    cartPending(true);
    try {
        for (const change of changes) {
            result = await postCart(location.href, change);
            if (!result.ok) error = result.message;
        }
    } catch {
        // Keep edited quantities visible and checkout blocked until a save or reload confirms them.
        cartMessage('Could not confirm the change. Reload to check your cart.', false);
        return;
    } finally {
        cart.inert = false;
        cart.removeAttribute('aria-busy');
    }

    replaceCart(result.html, focusId);
    cartPending(false);
    if (document.querySelector('#coupon-error')) {
        toast.classList.remove('show');
    } else if (error) {
        cartMessage(error, false);
    } else if (action !== 'update') {
        cartMessage(result.message, true);
    }
}

document.addEventListener('submit', function (event) {
    const form = event.target;
    if (!form.matches('[data-cart], #cart-contents form')) return;
    event.preventDefault();
    if (form.matches('[data-cart]')) {
        addToCart(form);
    } else {
        saveCart(form);
    }
});

function scheduleQuantityUpdate(input) {
    clearTimeout(quantityTimer);
    cartPending(true);
    quantityTimer = setTimeout(function () {
        if (input.value === '' && document.activeElement === input) return;
        saveCart();
    }, 400);
}

cart?.addEventListener('click', function (event) {
    const button = event.target.closest('[data-step]');
    if (!button) return;
    const input = button.form.elements.quantity;
    const next = Number(input.value) + Number(button.dataset.step);
    if (next > Number(input.max)) return cartMessage('Only ' + input.max + ' available.', false);
    input.value = Math.max(1, next);
    scheduleQuantityUpdate(input);
});

cart?.addEventListener('input', function (event) {
    const input = event.target;
    if (input.name === 'quantity') scheduleQuantityUpdate(input);
});

cart?.addEventListener('focusout', function (event) {
    const input = event.target;
    if (input.name === 'quantity' && input.value === '') {
        input.value = input.defaultValue;
        scheduleQuantityUpdate(input);
    }
});
