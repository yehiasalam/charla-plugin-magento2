<?php
namespace Charla\Widget\Block\Adminhtml\System\Config;

use Charla\Widget\Model\Config;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

/**
 * The "Connect with Charla" button of the configuration page.
 */
class Connect extends Field
{
    /** @var Config */
    private $charlaConfig;

    /** @var FormKey */
    private $formKey;

    /** @var SecureHtmlRenderer */
    private $secureRenderer;

    public function __construct(
        Context $context,
        Config $charlaConfig,
        FormKey $formKey,
        SecureHtmlRenderer $secureRenderer,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->charlaConfig = $charlaConfig;
        $this->formKey = $formKey;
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
            : __('Creates an integration for Charla, then takes you to Charla to sign in or sign up. The widget and your products are set up automatically.');

        $html = '<button type="button" id="charla-connect-button" class="action-default primary">'
            . '<span>' . $this->escapeHtml($label) . '</span></button>'
            . '<p class="note"><span>' . $hint . '</span></p>';

        // Posted as a form, so the request carries the form key
        $js = 'document.getElementById("charla-connect-button").addEventListener("click", function () {'
            . 'var form = document.createElement("form");'
            . 'form.method = "post";'
            . 'form.action = ' . json_encode($this->getUrl('charla/connect/start')) . ';'
            . 'var key = document.createElement("input");'
            . 'key.type = "hidden"; key.name = "form_key"; key.value = ' . json_encode($this->formKey->getFormKey()) . ';'
            . 'form.appendChild(key); document.body.appendChild(form); form.submit();'
            . '});';

        return $html . $this->secureRenderer->renderTag('script', ['type' => 'text/javascript'], $js, false);
    }
}
