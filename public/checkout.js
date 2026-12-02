/*!
 * SelfUPI popup checkout.
 *
 *   <script src="https://your-host/checkout.js"></script>
 *   SelfUpi.open({ url: paymentUrl, onSuccess, onFailure, onClose })
 *
 * The popup is an iframe pointed at this server's /pay/<order> page. The parent
 * page never sees the API key and never decides whether an order is paid — it
 * only reacts to the signed server state through your own backend.
 */
(function () {
  'use strict';

  if (window.SelfUpi && window.SelfUpi.__version) {
    return;
  }

  var currentScript = document.currentScript;
  var ORIGIN = currentScript && currentScript.src
    ? new URL(currentScript.src).origin
    : window.location.origin;

  var active = null;

  function sizeBox(box) {
    var vw = window.innerWidth;
    var vh = window.visualViewport ? window.visualViewport.height : window.innerHeight;

    if (vw <= 640) {
      box.style.width = Math.round(vw * 0.94) + 'px';
      box.style.height = Math.round(vh * 0.86) + 'px';
    } else {
      box.style.width = Math.min(880, Math.round(vw * 0.94)) + 'px';
      box.style.height = Math.min(620, Math.round(vh * 0.86)) + 'px';
    }
  }

  function close(reason) {
    if (!active) {
      return;
    }

    var handle = active;
    active = null;

    window.removeEventListener('message', handle.onMessage);
    window.removeEventListener('resize', handle.onResize);
    window.removeEventListener('keydown', handle.onKeydown);

    if (window.visualViewport) {
      window.visualViewport.removeEventListener('resize', handle.onResize);
    }

    document.documentElement.style.overflow = handle.previousOverflow;

    if (handle.backdrop.parentNode) {
      handle.backdrop.parentNode.removeChild(handle.backdrop);
    }

    if (typeof handle.options.onClose === 'function') {
      try {
        handle.options.onClose({ order_id: handle.orderId, reason: reason || 'closed' });
      } catch (error) {
        /* a merchant callback must never break the page */
      }
    }
  }

  function open(options) {
    options = options || {};

    var url;

    try {
      url = new URL(String(options.url || ''), ORIGIN);
    } catch (error) {
      throw new Error('SelfUpi: invalid payment url');
    }

    if (url.origin !== ORIGIN || url.pathname.indexOf('/pay/') !== 0) {
      throw new Error('SelfUpi: the payment url must come from your create-order call');
    }

    close('replaced');

    var orderId = url.pathname.split('/')[2] || null;

    var backdrop = document.createElement('div');
    backdrop.setAttribute('data-selfupi', 'backdrop');
    backdrop.style.cssText = [
      'position:fixed', 'inset:0', 'z-index:2147483646', 'display:flex',
      'align-items:center', 'justify-content:center',
      'background:rgba(15,23,42,.55)',
      '-webkit-backdrop-filter:blur(3px)', 'backdrop-filter:blur(3px)'
    ].join(';');

    var box = document.createElement('div');
    box.style.cssText = [
      'position:relative', 'box-sizing:border-box', 'border-radius:20px',
      'overflow:hidden', 'background:#fff',
      'box-shadow:0 30px 80px -20px rgba(2,6,23,.55)'
    ].join(';');

    var frame = document.createElement('iframe');
    url.searchParams.set('embed', '1');
    frame.src = url.toString();
    frame.title = 'SelfUPI checkout';
    frame.setAttribute('allow', 'clipboard-write');
    frame.style.cssText = 'display:block;width:100%;height:100%;border:0;background:#fff;';

    box.appendChild(frame);
    backdrop.appendChild(box);
    sizeBox(box);

    var finished = false;

    function onMessage(event) {
      if (event.origin !== ORIGIN || event.source !== frame.contentWindow || finished) {
        return;
      }

      var data = event.data;

      if (!data || typeof data.type !== 'string' || data.type.indexOf('selfupi:') !== 0) {
        return;
      }

      if (data.type === 'selfupi:resize' && typeof data.height === 'number') {
        return;
      }

      if (data.type === 'selfupi:paid') {
        finished = true;
        close('paid');
        callback(options.onSuccess, { order_id: data.order_id || orderId, status: 'paid' });
      } else if (data.type === 'selfupi:expired' || data.type === 'selfupi:failed') {
        finished = true;
        close('failed');
        callback(options.onFailure, {
          order_id: data.order_id || orderId,
          status: data.type === 'selfupi:expired' ? 'expired' : 'failed'
        });
      } else if (data.type === 'selfupi:close') {
        finished = true;
        close('cancelled');
        callback(options.onFailure, { order_id: data.order_id || orderId, status: 'cancelled' });
      }
    }

    function callback(fn, payload) {
      if (typeof fn === 'function') {
        try {
          fn(payload);
        } catch (error) {
          /* ignore merchant callback errors */
        }
      }
    }

    function onResize() {
      sizeBox(box);
    }

    function onKeydown(event) {
      if (event.key === 'Escape' && !finished) {
        finished = true;
        close('cancelled');
        callback(options.onFailure, { order_id: orderId, status: 'cancelled' });
      }
    }

    active = {
      backdrop: backdrop,
      options: options,
      orderId: orderId,
      onMessage: onMessage,
      onResize: onResize,
      onKeydown: onKeydown,
      previousOverflow: document.documentElement.style.overflow
    };

    window.addEventListener('message', onMessage);
    window.addEventListener('resize', onResize);
    window.addEventListener('keydown', onKeydown);

    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', onResize);
    }

    document.documentElement.style.overflow = 'hidden';
    document.body.appendChild(backdrop);

    return {
      close: function () {
        close('closed_by_merchant');
      }
    };
  }

  window.SelfUpi = {
    open: open,
    close: function () {
      close('closed_by_merchant');
    },
    origin: ORIGIN,
    __version: 1
  };
})();
