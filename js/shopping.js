/*
 * The cart is kept in the sessionStorage of the tab, with the token of the order.
 * The order is sent in the background, and sent again when the connection fails: the server records the
 * token with the payment, so an order that arrives twice is only paid once (lib/request_token.php).
 */
const CART_KEY = 'kfet-cart'
const TOKEN_KEY = 'kfet-order-token'
const ORDER_ATTEMPTS = 6
const ORDER_TIMEOUT = 20000     // ms, for each attempt

const ICONS = {
	cart: '<svg class="svg-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="20" r="1.6"/><circle cx="18" cy="20" r="1.6"/><path d="M1.5 3h3.2l2.6 12.2c.1.5.5.8 1 .8h9.6c.5 0 .9-.3 1-.8L21 7H6"/></svg>',
	close: '<svg class="svg-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>'
}

let orderInProgress = false

$(document).ready(() => {
	// Carts saved by the previous version of the site, one key per product
	for(let i = sessionStorage.length - 1; i >= 0; i--) {
		if(/^\d+$/.test(sessionStorage.key(i))) sessionStorage.removeItem(sessionStorage.key(i))
	}

	// Update the number of item in the cart
	updateCartItemCounter()
})

function getCart() {
	try {
		return JSON.parse(sessionStorage.getItem(CART_KEY)) || {}
	} catch(e) {
		return {}
	}
}

function saveCart(cart) {
	sessionStorage.setItem(CART_KEY, JSON.stringify(cart))
}

function clearCart() {
	sessionStorage.removeItem(CART_KEY)
	sessionStorage.removeItem(TOKEN_KEY)
	updateCartItemCounter()
}

/**
 * Kept until the order succeeds: sending the same cart again reuses it.
 */
function getOrderToken() {
	let token = sessionStorage.getItem(TOKEN_KEY)
	if(!token) {
		let bytes = new Uint8Array(16)
		crypto.getRandomValues(bytes)
		token = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('')
		sessionStorage.setItem(TOKEN_KEY, token)
	}
	return token
}

function cantLoadImg(img) {
	if($(img).next('.missing-img').length == 0) {
		$(img).after('<small class="missing-img text-danger">Impossible de charger l\'image.</small>')
	}

	$(img).attr('src', 'res/icon.svg')
}

function cancelOrder() {
	if(orderInProgress) return

	clearCart()

	// Close the cart
	toggleShop()
}

function updateItemTotal() {
	let number = parseInt($('#item-details-quantity').text())
	let unitPrice = parseFloat($('#item-details-price').text())
	let totalPrice = unitPrice * number

	$('#item-details-total').text(totalPrice.toFixed(2))
}

function showItemDetails(id, name, price, imgSrc) {
	// Remove previous events
	$('#item-details-submit').off('click')
	$('#item-details-add').off('click')
	$('#item-details-remove').off('click')

	// Update the modal informations
	$('#item-details-name').text(name)
	$('#item-details-src').attr('src', imgSrc)
	$('#item-details-price').text(price.toFixed(2))
	$('#item-details-quantity').text(1)	// Reset the quantity to 1

	updateItemTotal()

	// Add events on buttons
	$('#item-details-add').click(function() {
		let number = parseInt($('#item-details-quantity').text())
		if(number < 100) number++
		$('#item-details-quantity').text(number)

		updateItemTotal()
	})

	$('#item-details-remove').click(function() {
		let number = parseInt($('#item-details-quantity').text())
		if(number > 1) number--
		$('#item-details-quantity').text(number)

		updateItemTotal()
	})

	$('#item-details-submit').click(function() {
		let quantity = parseInt($('#item-details-quantity').text())
		addItemToCart(id, name, price, quantity)

		$('#item-details').modal('hide')

		// Remove the events
		$('#item-details-submit').off('click')
		$('#item-details-add').off('click')
		$('#item-details-remove').off('click')
	})

	// Show the modal
	$('#item-details').modal()
}

function addItemToCart(id, name, price, quantity) {
	// The cart can not change while it is being paid
	if(orderInProgress) return

	let cart = getCart()

	if(cart[id]) {
		cart[id].quantity = Math.min(100, cart[id].quantity + parseInt(quantity))
	} else {
		cart[id] = {
			'id': parseInt(id),
			'name': name,
			'price': parseFloat(price),
			'quantity': parseInt(quantity)
		}
	}

	saveCart(cart)
	updateCartItemCounter()
}

function updateCartItemCounter() {
	let itemCount = Object.values(getCart()).reduce((count, item) => count + item.quantity, 0)

	if(itemCount === 0 || $('#order-summary').hasClass('show')) {
		$('#cart-number-item').hide()
	} else {
		$('#cart-number-item').text(itemCount).show()
	}
}

function setOrderProgress(message) {
	$('#order-progress').text(message || '').toggle(!!message)
}

function setOrderInProgress(inProgress) {
	orderInProgress = inProgress
	$('#check-icon').toggleClass('busy', inProgress)
	$('#order-summary .remove-item, #cancel-order').prop('disabled', inProgress).toggleClass('invisible', inProgress)
}

function sleep(ms) {
	return new Promise(resolve => setTimeout(resolve, ms))
}

async function submitForm() {
	if(orderInProgress) return
	if(Object.keys(getCart()).length == 0) return

	let form = document.getElementById('order-summary-form')
	let token = getOrderToken()
	$(form).find('input[name=request_token]').remove()
	$(form).append($('<input type="hidden" name="request_token">').val(token))

	// Very old browsers: a normal post, the server redirects back to the home page
	if(!window.fetch || !window.AbortController) {
		setOrderInProgress(true)
		form.submit()
		return
	}

	setOrderInProgress(true)
	setOrderProgress('Paiement en cours…')

	for(let attempt = 1; attempt <= ORDER_ATTEMPTS; attempt++) {
		let controller = new AbortController()
		let timeout = setTimeout(() => controller.abort(), ORDER_TIMEOUT)

		try {
			let response = await fetch(form.action, {
				method: 'POST',
				body: new FormData(form),
				headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
				credentials: 'same-origin',
				cache: 'no-store',
				signal: controller.signal
			})
			clearTimeout(timeout)

			// Session lost: nothing was paid, the cart is kept
			if(response.status == 403) return endOrder('session_expired')

			// The server is overloaded or restarting: try again
			if(response.status >= 500) throw new Error('HTTP ' + response.status)

			// Something answered instead of the site (the check page of the host, an error page ...)
			if(!(response.headers.get('Content-Type') || '').includes('application/json')) return endOrder('unexpected')

			let result = await response.json()
			return endOrder(result.status, result.credit)
		} catch(e) {
			clearTimeout(timeout)
			if(attempt == ORDER_ATTEMPTS) break

			setOrderProgress('Connexion difficile, nouvel essai (' + (attempt + 1) + '/' + ORDER_ATTEMPTS + ')… Ne ferme pas la page.')
			await sleep(Math.min(1000 * 2 ** (attempt - 1), 8000))
		}
	}

	endOrder('offline')
}

/**
 * Shows the result of the order. The cart is only emptied when the order is paid.
 */
function endOrder(status, credit) {
	setOrderInProgress(false)
	setOrderProgress('')

	if(credit !== undefined && credit !== null) {
		$('.index-money').text('Solde : ' + Number(credit).toFixed(2) + ' €')
	}

	if($('#order-summary').hasClass('show')) toggleShop()

	showStatusMessage('command', status)

	if(status == 'unexpected') setTimeout(() => window.location.reload(), 4000)
}

function setCartIcon(open) {
	$('#cart-icon').html(open ? ICONS.close : ICONS.cart)
}

function toggleShop() {
	// Hide the item-details
	$('#item-details').modal('hide')

	let modal = $('#order-summary')

	// Check if the modal is shown
	if(modal.hasClass('show')) {
		// Close the modal
		modal.modal('hide')

		// Replace the close icon with the cart
		setCartIcon(false)

		updateCartItemCounter()

		// Hide the check button
		$('#check-icon').hide()

		// Clear the summary
		$('#order-summary-content').empty()

		return
	}

	// Add all items
	for(let item of Object.values(getCart())) {
		addCartItem(item.id, item.name, item.quantity, item.price)
	}

	// Set the total price
	let totalPrice = updateCartTotalPrice()

	// Set the icons
	setCartIcon(true)
	$('#cart-number-item').hide()

	if(totalPrice > 0)
		$('#check-icon').show()
	else {
		$('#order-summary-content').append('<img class="img-fluid mx-auto d-block" src="res/empty-john-travolta.gif" loading="lazy"><p class="text-center">Votre panier est vide !</p>')
	}

	// Show the cart
	$('#order-summary').modal('show')
}

function updateCartTotalPrice() {
	let totalPrice = Object.values(getCart()).reduce((total, item) => total + item.price * item.quantity, 0)

	// Set the total price
	$('#order-summary-total').text(totalPrice.toFixed(2))

	return totalPrice
}

function removeItem(id) {
	if(orderInProgress) return

	$('#order-item-' + id).remove()

	let cart = getCart()
	delete cart[id]
	saveCart(cart)

	if(updateCartTotalPrice() == 0) $('#check-icon').hide()
}

function addCartItem(id, name, quantity, price) {
	// Built with text(): a product name must never be read as HTML
	let item = $('<li class="list-group-item">').attr('id', 'order-item-' + id)
	item.append($('<span class="badge badge-secondary badge-pill">').text(quantity))
	item.append($('<span class="ml-2">').text(name))
	item.append($('<span class="float-right ml-3 text-secondary clickable remove-item">x</span>').on('click', () => removeItem(id)))
	item.append($('<span class="float-right">').text((quantity * price).toFixed(2) + ' €'))
	item.append($('<input type="hidden">').attr('name', 'items[' + id + ']').val(quantity))

	$('#order-summary-content').append(item)
}
