<?php
namespace Charla\Widget\Block\Adminhtml\System\Config;

use Charla\Widget\Model\Config;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

/**
 * The "Connect with Charla" button of the configuration page.
 */
class Connect extends Field
{
    /** @var Config */
    private $charlaConfig;

    /** @var SecureHtmlRenderer */
    private $secureRenderer;

    public function __construct(
        Context $context,
        Config $charlaConfig,
        SecureHtmlRenderer $secureRenderer,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->charlaConfig = $charlaConfig;
        $this->secureRenderer = $secureRenderer;
    }

    public function render(AbstractElement $element)
    {
        // Spans the whole row, without the scope label and the "Use system value" checkbox
        return '<tr><td colspan="4">' . $this->_getElementHtml($element) . '</td></tr>';
    }

    protected function _getElementHtml(AbstractElement $element)
    {
        $connected = $this->charlaConfig->getPropertyId() !== '';
        $label = $connected ? __('Reconnect with Charla') : __('Connect with Charla');
        $hint = $connected
            ? __('This store is connected to the Charla property %1.', $this->escapeHtml($this->charlaConfig->getPropertyId()))
            : __('Connect your store to an existing or new Charla account. The chat widget will be automatically installed and your product catalog will be synced.');

        $html = '';
        if (!$connected) {
            $imageUrl = $this->getViewFileUrl('Charla_Widget::images/onboarding.png');
            $html .= '<p><img src="' . $this->escapeHtmlAttr($imageUrl) . '" alt="" style="width: 600px;" /></p>';
        }

        $html .= '<button type="button" id="charla-connect-button" class="action-default primary">'
            . '<span>' . $this->escapeHtml($label) . '</span></button>';
        if ($connected) {
            $html .= ' <button type="button" id="charla-disconnect-button" class="action-default">'
                . '<span>' . $this->escapeHtml(__('Disconnect')) . '</span></button>';
        }
        $html .= '<p class="note"><span>' . $hint . '</span></p>';

        // Posted as a form, so the request carries the form key
        $js = 'function charlaPost(url) {'
            . 'var form = document.createElement("form");'
            . 'form.method = "post";'
            . 'form.action = url;'
            . 'var key = document.createElement("input");'
            . 'key.type = "hidden"; key.name = "form_key"; key.value = ' . json_encode($this->formKey->getFormKey()) . ';'
            . 'form.appendChild(key); document.body.appendChild(form); form.submit();'
            . '}'
            . 'document.getElementById("charla-connect-button").addEventListener("click", function () {'
            . 'charlaPost(' . json_encode($this->getUrl('charla/connect/start')) . ');'
            . '});';

        if ($connected) {
            $js .= 'document.getElementById("charla-disconnect-button").addEventListener("click", function () {'
                . 'if (confirm(' . json_encode((string) __('Disconnect this store from Charla? Charla stops syncing your products and the widget is no longer shown.')) . ')) {'
                . 'charlaPost(' . json_encode($this->getUrl('charla/connect/disconnect')) . ');'
                . '}'
                . '});';
        }

        return $html . $this->secureRenderer->renderTag('script', ['type' => 'text/javascript'], $js, false);
    }
}
