# Charla Widget Magento2 Extension

Adds the Charla live chat widget to your Adobe Commerce / Magento Open Source store and keeps your products in sync with Charla's chatbot.

## Connect your store

1. Install the module and run `bin/magento setup:upgrade && bin/magento cache:flush`.
2. In the admin go to **Stores > Configuration > Charla > Widget Settings** and click **Connect with Charla**.
3. Sign in or sign up on Charla. That's it: the module creates a "Charla" integration (**System > Extensions > Integrations**), Charla receives its credentials, sets the Property ID in this module, imports your products and subscribes to product changes.

The integration gives Charla read access to products, categories, orders and shipments (to answer order questions), and the right to configure this module. Removing the integration disconnects Charla.

Product changes are sent from the module to Charla when a product is saved or deleted (`catalog_product_save_commit_after`, `catalog_product_delete_commit_after`), signed with a secret only Charla and your store know.

Requirements: the store must be reachable from the internet, since Charla calls the Magento REST API (`/rest/V1/...`).

For support please browse to https://charla.com


