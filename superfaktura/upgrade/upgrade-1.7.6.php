<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/** @param SuperFaktura $module */
function upgrade_module_1_7_6($module): bool
{
    return $module->installOrderInvoiceStorage();
}