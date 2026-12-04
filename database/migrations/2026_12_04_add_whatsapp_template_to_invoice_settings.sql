-- Add customizable WhatsApp Invoice Message Template column to invoice_settings
ALTER TABLE `invoice_settings`
    ADD COLUMN `whatsapp_message_template` TEXT NULL AFTER `thermal_footer_note`;
