// Utility functions
function getURLParameter(sParam) {
    var sPageURL = window.location.search.substring(1);
    var sURLVariables = sPageURL.split('&');
    for (var i = 0; i < sURLVariables.length; i++)
    {
        var sParameterName = sURLVariables[i].split('=');
        if (sParameterName[0] == sParam)
        {
            return (sParameterName.length == 1) ? sParameterName[0] :  sParameterName[1];
        }
    }
}

let statusMessages = []

// The order was paid: show what was in the cart, then empty it
const PAID_ORDER_STATUSES = ['success_order', 'cacolac_1', 'cacolac_2']

class StatusMessage {

    constructor(name, messages) {
        this.name = name
        this.messages = messages

        this.status = getURLParameter(name + '_status')
        if(this.status != null) {
            this.addMessage(this.status, messages[this.status])
        }
    }

    addMessage(messageName, messageContent) {
        if(messageContent === undefined) messageContent = 'Une erreur inattendue est survenue (' + messageName + ').'

        let modal = $(`
        <div class="modal fade bd-example-modal-lg" tabindex="-1" role="dialog">
            <div class="modal-dialog modal modal-dialog-centered">
                <div class="modal-content bg-light">
                    <div class="modal-body">
                        <h5 class="modal-title"></h5>
                        <div class="inner-message"></div>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Fermer">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        `);
        modal.attr('id', this.name + '-' + messageName)
        // The messages are written by the site, some with HTML
        modal.find('.modal-title').html(messageContent)

        $('body').append(modal)
        modal.on('hidden.bs.modal', () => modal.remove())

        let paid = this.name == 'command' && PAID_ORDER_STATUSES.includes(messageName)

        if(paid && typeof getCart === 'function') {
            let items = Object.values(getCart())
            let totalPrice = items.reduce((total, item) => total + item.price * item.quantity, 0)

            let list = $('<ul class="inner-message-list"></ul>')
            for(let item of items) list.append(createItem(item.name, item.quantity, item.price))

            modal.find('.inner-message')
                .append($('<h6></h6>').text('Récapitulatif de la commande (' + totalPrice.toFixed(2) + ' €)'))
                .append(list)
        }

        modal.modal()
        window.history.replaceState(null, null, window.location.pathname);

        // The order is paid, or was already paid by a previous try
        if((paid || messageName == 'already_ordered') && typeof clearCart === 'function') {
            clearCart()
        }
    }
}

function addStatusMessage(name, messages) {
    statusMessages.push(new StatusMessage(name, messages));
}

/**
 * Shows a message registered with addStatusMessage(), without loading a page.
 */
function showStatusMessage(name, status) {
    let statusMessage = statusMessages.find(message => message.name == name)
    if(statusMessage) statusMessage.addMessage(status, statusMessage.messages[status])
}

function createItem(name, quantity, price) {
    let item = $('<li class="list-group-item"></li>')
    item.append($('<span class="badge badge-pill" style="background-color: #ff8c00;"></span>').text(quantity))
    item.append($('<span class="ml-2"></span>').text(name))
    item.append($('<span class="float-right"></span>').text((quantity * price).toFixed(2) + ' €'))
    return item
}
