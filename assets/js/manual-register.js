/**
 * PUDO Manual Registration JavaScript
 */
;(function ($) {
  'use strict'

  // Initialize when document is ready
  $(document).ready(function () {
    // Handle order search
    $('#pudo-order-search-btn').on('click', function () {
      searchOrder()
    })

    // Allow enter key in search field to trigger search
    $('#pudo-order-search').on('keypress', function (e) {
      if (e.which === 13) {
        e.preventDefault()
        searchOrder()
      }
    })

    // Handle form submission
    $('#pudo-submit-registration').on('click', function () {
      submitRegistration()
    })
  })

  /**
   * Search for an order
   */
  function searchOrder () {
    var searchTerm = $('#pudo-order-search').val().trim()

    if (!searchTerm) {
      showResult('Please enter an order ID or customer email', false)
      return
    }

    // Show loading indicator
    $('#pudo-order-search-results').html('<p>Searching...</p>')

    // Send AJAX request
    $.ajax({
      url: pudoManualRegister.ajaxUrl,
      type: 'POST',
      data: {
        action: 'woo_pudo_search_order',
        search: searchTerm,
        nonce: pudoManualRegister.nonce
      },
      success: function (response) {
        if (response.success) {
          handleOrderSearchSuccess(response.data)
        } else {
          $('#pudo-order-search-results').html(
            '<p class="pudo-error">' + response.data + '</p>'
          )
        }
      },
      error: function () {
        $('#pudo-order-search-results').html(
          '<p class="pudo-error">Error connecting to server</p>'
        )
      }
    })
  }

  /**
   * Handle successful order search
   */
  function handleOrderSearchSuccess (data) {
    if (data.type === 'single') {
      // Single order found - populate form
      populateFormWithOrderData(data)
      $('#pudo-order-search-results').html(
        '<p class="pudo-success">Order details loaded</p>'
      )
    } else if (data.type === 'multiple') {
      // Multiple orders found - display list
      displayOrdersList(data.orders)
    }
  }

  /**
   * Display list of orders for selection
   */
  function displayOrdersList (orders) {
    var resultsHtml = '<div class="pudo-orders-list">'
    resultsHtml += '<p>Multiple orders found. Please select one:</p>'
    resultsHtml += '<table class="wp-list-table widefat fixed striped">'
    resultsHtml += '<thead><tr>'
    resultsHtml += '<th>Order #</th>'
    resultsHtml += '<th>Date</th>'
    resultsHtml += '<th>Status</th>'
    resultsHtml += '<th>Total</th>'
    resultsHtml += '<th>Action</th>'
    resultsHtml += '</tr></thead>'
    resultsHtml += '<tbody>'

    orders.forEach(function (order) {
      resultsHtml += '<tr>'
      resultsHtml += '<td>' + order.number + '</td>'
      resultsHtml += '<td>' + order.date + '</td>'
      resultsHtml += '<td>' + order.status + '</td>'
      resultsHtml += '<td>' + order.total + '</td>'
      resultsHtml +=
        '<td><button type="button" class="button load-order-btn" data-order-id="' +
        order.id +
        '">Load</button></td>'
      resultsHtml += '</tr>'
    })

    resultsHtml += '</tbody></table></div>'

    $('#pudo-order-search-results').html(resultsHtml)

    // Add click event to load buttons
    $('.load-order-btn').on('click', function () {
      var orderId = $(this).data('order-id')

      // Send AJAX request to get order details
      $.ajax({
        url: pudoManualRegister.ajaxUrl,
        type: 'POST',
        data: {
          action: 'woo_pudo_search_order',
          search: orderId,
          nonce: pudoManualRegister.nonce
        },
        success: function (response) {
          if (response.success) {
            populateFormWithOrderData(response.data)
            $('#pudo-order-search-results').html(
              '<p class="pudo-success">Order details loaded</p>'
            )
          } else {
            $('#pudo-order-search-results').html(
              '<p class="pudo-error">' + response.data + '</p>'
            )
          }
        },
        error: function () {
          $('#pudo-order-search-results').html(
            '<p class="pudo-error">Error connecting to server</p>'
          )
        }
      })
    })
  }

  /**
   * Populate the form with order data
   */
  function populateFormWithOrderData (data) {
    // Set order ID
    $('#pudo-order-id').val(data.order_id)

    // Set customer details
    $('#pudo-member-name').val(data.customer.name)
    $('#pudo-member-email').val(data.customer.email)
    $('#pudo-member-mobile').val(data.customer.phone)
    $('#pudo-member-address').val(data.customer.address)
    $('#pudo-member-city').val(data.customer.city)
    $('#pudo-member-province').val(data.customer.province)
    $('#pudo-member-postal').val(data.customer.postal)

    // If this is a PUDO order and we have PUDO details, set the dealer number
    if (data.is_pudo && data.pudo_details) {
      $('#pudo-dealer-no').val(data.pudo_details.serial)
    }
  }

  /**
   * Submit registration to PUDO
   */
  function submitRegistration () {
    // Get all form values
    var dealerNo = $('#pudo-dealer-no').val().trim()
    var orderId = $('#pudo-order-id').val().trim()
    var trackingNumber = $('#pudo-tracking-number').val().trim()
    var carrier = $('#pudo-carrier').val().trim()

    var memberName = $('#pudo-member-name').val().trim()
    var memberEmail = $('#pudo-member-email').val().trim()
    var memberMobile = $('#pudo-member-mobile').val().trim()
    var memberAddress = $('#pudo-member-address').val().trim()
    var memberCity = $('#pudo-member-city').val().trim()
    var memberProvince = $('#pudo-member-province').val().trim()
    var memberPostal = $('#pudo-member-postal').val().trim()

    // Validate required fields
    if (
      !dealerNo ||
      !trackingNumber ||
      !memberName ||
      !memberEmail ||
      !memberMobile ||
      !memberAddress ||
      !memberCity ||
      !memberProvince ||
      !memberPostal
    ) {
      showResult('Please fill in all required fields', false)
      return
    }

    // Show loading state
    $('#pudo-submit-registration').prop('disabled', true).text('Registering...')
    $('#pudo-result').removeClass('pudo-success pudo-error').empty()

    // Send AJAX request
    $.ajax({
      url: pudoManualRegister.ajaxUrl,
      type: 'POST',
      data: {
        action: 'woo_pudo_manual_register',
        nonce: pudoManualRegister.nonce,
        dealerNo: dealerNo,
        orderId: orderId,
        trackingNumber: trackingNumber,
        carrier: carrier,
        memberName: memberName,
        memberEmail: memberEmail,
        memberMobile: memberMobile,
        memberAddress: memberAddress,
        memberCity: memberCity,
        memberProvince: memberProvince,
        memberPostal: memberPostal
      },
      success: function (response) {
        if (response.success) {
          showResult(
            'Tracking number successfully registered with PUDO!' +
              (response.data.pudoNo
                ? '<br>PUDO Member Number: ' + response.data.pudoNo
                : '') +
              (response.data.trackingNumber
                ? '<br>Tracking Number: ' + response.data.trackingNumber
                : ''),
            true
          )

          // Clear tracking number field for next registration
          $('#pudo-tracking-number').val('')
        } else {
          showResult('Error: ' + response.data, false)
        }

        $('#pudo-submit-registration')
          .prop('disabled', false)
          .text('Register with PUDO')
      },
      error: function () {
        showResult('Error connecting to server', false)
        $('#pudo-submit-registration')
          .prop('disabled', false)
          .text('Register with PUDO')
      }
    })
  }

  /**
   * Show a result message
   */
  function showResult (message, isSuccess) {
    var resultElement = $('#pudo-result')
    resultElement
      .removeClass('pudo-success pudo-error')
      .addClass(isSuccess ? 'pudo-success' : 'pudo-error')
      .html(message)
  }
})(jQuery)
