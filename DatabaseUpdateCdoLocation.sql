-- Update only the original sample boarding-house address on existing installs.
UPDATE system_settings
SET setting_value = '123 Mabini Street, Barangay 1, Cagayan de Oro City'
WHERE setting_key = 'address'
  AND setting_value = '123 Mabini Street, Barangay Poblacion, Pagadian City';
