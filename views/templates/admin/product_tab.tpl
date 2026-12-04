{**
 * Amazon Marketplace Pro
 *
 *  @author    IntelliPresta
 *  @copyright 2026 IntelliPresta
 *  @license   Proprietary. See LICENSE.txt - redistribution prohibited.
 *}
{*
 * Amazon panel inside the PrestaShop product page.
 * Every control here overrides the profile / rules / global settings.
 *}

{include file=$smarty.current_dir|cat:'/form_controls.tpl'}
<div class="panel{if $mkpro_ps17} mkpro-ps17{/if}" id="amzpro-product-panel">
    <h3><i class="icon-amazon"></i> {l s='Amazon Marketplace Pro' mod='amazonmarketplacepro'}</h3>

    <input type="hidden" name="amzpro_tab_present" value="1" />
    <input type="hidden" name="amzpro_id_shop" value="{$amzpro_id_shop|intval}" />

    {if $amzpro_multistore}
        <div class="alert alert-warning">
            {if $amzpro_scope_all}
                {l s='These settings apply to:' mod='amazonmarketplacepro'} <strong>{l s='all shops' mod='amazonmarketplacepro'}</strong>.
                {l s='A shop that saved its own settings for this product keeps them.' mod='amazonmarketplacepro'}
            {else}
                {l s='These settings apply to:' mod='amazonmarketplacepro'} <strong>{$amzpro_scope_shop|escape:'htmlall':'UTF-8'}</strong>.
                {if !$amzpro_scope_own}
                    {l s='This shop uses the settings saved for all shops until you save the product here.' mod='amazonmarketplacepro'}
                {/if}
            {/if}
        </div>
    {/if}

    <div class="alert alert-info">
        {l s='These settings apply to this product only and take precedence over the listing profile, the category/manufacturer/supplier rules and the global settings. Leave a field empty to inherit.' mod='amazonmarketplacepro'}
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Sync this product to Amazon' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <select name="amzpro_sync" class="form-control">
                <option value="1"{if $amzpro.sync} selected="selected"{/if}>{l s='Yes' mod='amazonmarketplacepro'}</option>
                <option value="0"{if !$amzpro.sync} selected="selected"{/if}>{l s='No — exclude from every export' mod='amazonmarketplacepro'}</option>
            </select>
        </div>
    </div>

    {if $amzpro_combinations}
    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Combinations sent to Amazon' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <input type="hidden" name="amzpro_combos_present" value="1" />
            {foreach from=$amzpro_combinations item=combo}
                <div class="checkbox"><label>
                    <input type="checkbox" name="amzpro_combo_send[]" value="{$combo.id|intval}"{if $combo.send} checked="checked"{/if} />
                    {$combo.name|escape:'htmlall':'UTF-8'}{if $combo.reference} <span class="text-muted">({$combo.reference|escape:'htmlall':'UTF-8'})</span>{/if}
                </label></div>
            {/foreach}
            <p class="help-block">{l s='Untick a combination to keep it off Amazon; the ticked ones are sent as usual. If an unticked one is already on Amazon, it appears in System > Tools > Delete Listings from Amazon after the next full sync, where you can remove it.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Combinations on Amazon are' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <select name="amzpro_separate_combinations" id="amzpro-separate" class="form-control">
                <option value="0"{if !$amzpro.separate_combinations} selected="selected"{/if}>{l s='Options of this product (one Amazon page with variations)' mod='amazonmarketplacepro'}</option>
                <option value="1"{if $amzpro.separate_combinations} selected="selected"{/if}>{l s='Separate products, each with its own settings' mod='amazonmarketplacepro'}</option>
            </select>
            <p class="help-block">{l s='Separate products: each combination gets its own Amazon page, named after the product and its attributes, and can have its own settings below. A setting left empty follows the settings of the product on this tab. The brand is always the product\'s.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div id="amzpro-combo-settings"{if !$amzpro.separate_combinations} style="display:none;"{/if}>
        {foreach from=$amzpro_combinations item=combo}
            {assign var=own value=$combo.own}
            {assign var=cid value=$combo.id|intval}
            <details class="amzpro-combo"{if $own} open="open"{/if}>
                <summary>
                    <strong>{$combo.name|escape:'htmlall':'UTF-8'}</strong>{if $combo.reference} <span class="text-muted">({$combo.reference|escape:'htmlall':'UTF-8'})</span>{/if}
                    {if $combo.own_count}<span class="badge">{$combo.own_count|intval}</span>{/if}
                </summary>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Send price / send quantity' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2">
                        <select name="amzpro_combo[{$cid|intval}][sync_price]" class="form-control" title="{l s='Price' mod='amazonmarketplacepro'}">
                            <option value="">{l s='Price' mod='amazonmarketplacepro'}: {l s='same as the product' mod='amazonmarketplacepro'}</option>
                            <option value="1"{if isset($own.sync_price) && $own.sync_price} selected="selected"{/if}>{l s='Price' mod='amazonmarketplacepro'}: {l s='Yes' mod='amazonmarketplacepro'}</option>
                            <option value="0"{if isset($own.sync_price) && !$own.sync_price} selected="selected"{/if}>{l s='Price' mod='amazonmarketplacepro'}: {l s='No' mod='amazonmarketplacepro'}</option>
                        </select>
                    </div>
                    <div class="col-lg-2">
                        <select name="amzpro_combo[{$cid|intval}][sync_quantity]" class="form-control" title="{l s='Quantity' mod='amazonmarketplacepro'}">
                            <option value="">{l s='Quantity' mod='amazonmarketplacepro'}: {l s='same as the product' mod='amazonmarketplacepro'}</option>
                            <option value="1"{if isset($own.sync_quantity) && $own.sync_quantity} selected="selected"{/if}>{l s='Quantity' mod='amazonmarketplacepro'}: {l s='Yes' mod='amazonmarketplacepro'}</option>
                            <option value="0"{if isset($own.sync_quantity) && !$own.sync_quantity} selected="selected"{/if}>{l s='Quantity' mod='amazonmarketplacepro'}: {l s='No' mod='amazonmarketplacepro'}</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Stock forcing' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-4">
                        <select name="amzpro_combo[{$cid|intval}][stock_force]" class="form-control">
                            <option value="">{l s='Same as the product' mod='amazonmarketplacepro'}</option>
                            <option value="real"{if isset($own.force_in_stock) && !$own.force_in_stock && !$own.force_out_of_stock} selected="selected"{/if}>{l s='Send the real quantity' mod='amazonmarketplacepro'}</option>
                            <option value="in"{if !empty($own.force_in_stock)} selected="selected"{/if}>{l s='Always in stock (send 999)' mod='amazonmarketplacepro'}</option>
                            <option value="out"{if !empty($own.force_out_of_stock)} selected="selected"{/if}>{l s='Always out of stock (send 0)' mod='amazonmarketplacepro'}</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Stock buffer (security margin)' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2"><input type="number" min="0" name="amzpro_combo[{$cid|intval}][stock_buffer]" value="{if isset($own.stock_buffer)}{$own.stock_buffer|intval}{/if}" class="form-control" /></div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Override price' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2"><input type="number" step="0.01" min="0" name="amzpro_combo[{$cid|intval}][override_price]" value="{if isset($own.override_price)}{$own.override_price|escape:'htmlall':'UTF-8'}{/if}" class="form-control" /></div>
                    <label class="control-label col-lg-2">{l s='Price markup' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2"><input type="text" name="amzpro_combo[{$cid|intval}][price_markup]" value="{if isset($own.price_markup)}{$own.price_markup|escape:'htmlall':'UTF-8'}{/if}" class="form-control" placeholder="10% / 2.50" /></div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Override SKU' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2"><input type="text" name="amzpro_combo[{$cid|intval}][override_sku]" value="{if isset($own.override_sku)}{$own.override_sku|escape:'htmlall':'UTF-8'}{/if}" class="form-control" /></div>
                    <label class="control-label col-lg-2">{l s='ASIN' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2"><input type="text" name="amzpro_combo[{$cid|intval}][asin]" value="{if isset($own.asin)}{$own.asin|escape:'htmlall':'UTF-8'}{/if}" class="form-control" /></div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='GTIN exemption (own brand)' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2">
                        <select name="amzpro_combo[{$cid|intval}][gtin_exempt]" class="form-control">
                            <option value="">{l s='Same as the product' mod='amazonmarketplacepro'}</option>
                            <option value="1"{if isset($own.gtin_exempt) && $own.gtin_exempt} selected="selected"{/if}>{l s='Yes' mod='amazonmarketplacepro'}</option>
                            <option value="0"{if isset($own.gtin_exempt) && !$own.gtin_exempt} selected="selected"{/if}>{l s='No' mod='amazonmarketplacepro'}</option>
                        </select>
                    </div>
                    <label class="control-label col-lg-2">{l s='Fulfilled by Amazon (FBA)' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2">
                        <select name="amzpro_combo[{$cid|intval}][is_fba]" class="form-control">
                            <option value="">{l s='Same as the product' mod='amazonmarketplacepro'}</option>
                            <option value="0"{if isset($own.is_fba) && !$own.is_fba} selected="selected"{/if}>{l s='No — I ship it (MFN)' mod='amazonmarketplacepro'}</option>
                            <option value="1"{if isset($own.is_fba) && $own.is_fba} selected="selected"{/if}>{l s='Yes — Amazon ships it (AFN)' mod='amazonmarketplacepro'}</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Handling time (days)' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2"><input type="number" min="0" name="amzpro_combo[{$cid|intval}][lead_time]" value="{if isset($own.lead_time)}{$own.lead_time|intval}{/if}" class="form-control" /></div>
                    <label class="control-label col-lg-2">{l s='Shipping template' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2"><input type="text" name="amzpro_combo[{$cid|intval}][shipping_template]" value="{if isset($own.shipping_template)}{$own.shipping_template|escape:'htmlall':'UTF-8'}{/if}" class="form-control" /></div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Browse node' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2"><input type="text" name="amzpro_combo[{$cid|intval}][browse_node]" value="{if isset($own.browse_node)}{$own.browse_node|escape:'htmlall':'UTF-8'}{/if}" class="form-control" /></div>
                    <label class="control-label col-lg-2">{l s='Condition' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2">
                        <select name="amzpro_combo[{$cid|intval}][condition_type]" class="form-control">
                            <option value="">{l s='Same as the product' mod='amazonmarketplacepro'}</option>
                            {foreach from=$amzpro_condition_types item=ckey}
                                <option value="{$ckey|escape:'htmlall':'UTF-8'}"{if isset($own.condition_type) && $own.condition_type == $ckey} selected="selected"{/if}>{if $ckey == 'new_new'}{l s='New' mod='amazonmarketplacepro'}{elseif $ckey == 'used_like_new'}{l s='Used - Like New' mod='amazonmarketplacepro'}{elseif $ckey == 'used_very_good'}{l s='Used - Very Good' mod='amazonmarketplacepro'}{elseif $ckey == 'used_good'}{l s='Used - Good' mod='amazonmarketplacepro'}{elseif $ckey == 'used_acceptable'}{l s='Used - Acceptable' mod='amazonmarketplacepro'}{elseif $ckey == 'collectible_like_new'}{l s='Collectible - Like New' mod='amazonmarketplacepro'}{else}{l s='Refurbished' mod='amazonmarketplacepro'}{/if}</option>
                            {/foreach}
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Condition note' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-6"><textarea name="amzpro_combo[{$cid|intval}][condition_note]" class="form-control" rows="2" maxlength="2000">{if isset($own.condition_note)}{$own.condition_note|escape:'htmlall':'UTF-8'}{/if}</textarea></div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Key product features' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-6"><textarea name="amzpro_combo[{$cid|intval}][bullet_points]" class="form-control" rows="3" placeholder="{l s='One bullet point per line (max 5 lines, 500 characters each)' mod='amazonmarketplacepro'}">{if isset($own.bullet_points)}{$own.bullet_points|escape:'htmlall':'UTF-8'}{/if}</textarea></div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='GPSR contact' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2"><input type="text" name="amzpro_combo[{$cid|intval}][gpsr_contact]" value="{if isset($own.gpsr_contact)}{$own.gpsr_contact|escape:'htmlall':'UTF-8'}{/if}" class="form-control" /></div>
                    <label class="control-label col-lg-2">{l s='Transparency code' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2"><input type="text" name="amzpro_combo[{$cid|intval}][transparency_code]" value="{if isset($own.transparency_code)}{$own.transparency_code|escape:'htmlall':'UTF-8'}{/if}" class="form-control" /></div>
                </div>
                <div class="form-group">
                    <label class="control-label col-lg-3">{l s='Gift options' mod='amazonmarketplacepro'}</label>
                    <div class="col-lg-2">
                        <select name="amzpro_combo[{$cid|intval}][gift_option]" class="form-control">
                            <option value="">{l s='Same as the product' mod='amazonmarketplacepro'}</option>
                            <option value="1"{if isset($own.gift_option) && $own.gift_option} selected="selected"{/if}>{l s='Yes' mod='amazonmarketplacepro'}</option>
                            <option value="0"{if isset($own.gift_option) && !$own.gift_option} selected="selected"{/if}>{l s='No' mod='amazonmarketplacepro'}</option>
                        </select>
                    </div>
                </div>
            </details>
        {/foreach}
    </div>
    <style>
        #amzpro-combo-settings .amzpro-combo { border: 1px solid #dfe5e7; border-radius: 4px; margin: 0 0 8px; padding: 6px 12px; }
        #amzpro-combo-settings .amzpro-combo > summary { cursor: pointer; padding: 4px 0; }
        #amzpro-combo-settings .amzpro-combo[open] > summary { margin-bottom: 10px; border-bottom: 1px solid #eef1f2; }
        #amzpro-combo-settings .badge { margin-left: 6px; }
        #amzpro-combo-settings select.form-control, #amzpro-combo-settings input.form-control { min-width: 260px; }
    </style>
    <script>
        (function () {
            var select = document.getElementById('amzpro-separate');
            var block = document.getElementById('amzpro-combo-settings');
            if (select && block) {
                select.addEventListener('change', function () {
                    block.style.display = (select.value === '1') ? '' : 'none';
                });
            }
        })();
    </script>
    {/if}

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Send price / send quantity' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <label class="checkbox-inline"><input type="checkbox" name="amzpro_sync_price" value="1"{if $amzpro.sync_price} checked="checked"{/if} /> {l s='Price' mod='amazonmarketplacepro'}</label>
            <label class="checkbox-inline"><input type="checkbox" name="amzpro_sync_quantity" value="1"{if $amzpro.sync_quantity} checked="checked"{/if} /> {l s='Quantity' mod='amazonmarketplacepro'}</label>
            <p class="help-block">{l s='Unticking one leaves that value untouched on Amazon (useful when you reprice on Amazon itself).' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Stock forcing' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <select name="amzpro_stock_force" class="form-control">
                <option value=""{if !$amzpro.force_in_stock && !$amzpro.force_out_of_stock} selected="selected"{/if}>{l s='Send the real quantity' mod='amazonmarketplacepro'}</option>
                <option value="in"{if $amzpro.force_in_stock} selected="selected"{/if}>{l s='Always in stock (send 999)' mod='amazonmarketplacepro'}</option>
                <option value="out"{if $amzpro.force_out_of_stock} selected="selected"{/if}>{l s='Always out of stock (send 0)' mod='amazonmarketplacepro'}</option>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Stock buffer (security margin)' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="number" min="0" name="amzpro_stock_buffer" value="{if $amzpro.stock_buffer >= 0}{$amzpro.stock_buffer|intval}{/if}" class="form-control" />
            <p class="help-block">{l s='Units of this product kept back from Amazon: with 2 and 10 in stock, Amazon sees 8. Empty = the stock buffer of the module settings.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Override price' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="number" step="0.01" min="0" name="amzpro_override_price" value="{if $amzpro.override_price > 0}{$amzpro.override_price|escape:'htmlall':'UTF-8'}{/if}" class="form-control" />
            <p class="help-block">{l s='Sent instead of the shop price (markups and pricing rules are skipped). Empty = use the shop price.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Price markup' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="text" name="amzpro_price_markup" value="{$amzpro.price_markup|escape:'htmlall':'UTF-8'}" class="form-control" placeholder="10% / 2.50" />
            <p class="help-block">{l s='This product\'s own markup on Amazon: a percentage ("10%") or an amount ("2.50"). It replaces the category, manufacturer and supplier markups for this product. Empty = use those.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Override SKU' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="text" name="amzpro_override_sku" value="{$amzpro.override_sku|escape:'htmlall':'UTF-8'}" class="form-control" />
            <p class="help-block">{l s='Use when this product already exists in your Amazon inventory under a different seller SKU. Used for both listing updates and order matching.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='ASIN' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="text" name="amzpro_asin" value="{$amzpro.asin|escape:'htmlall':'UTF-8'}" class="form-control" />
            <p class="help-block">{l s='Attach the offer to a known Amazon catalogue page instead of letting Amazon match it by barcode.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='GTIN exemption (own brand)' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <label class="checkbox-inline"><input type="checkbox" name="amzpro_gtin_exempt" value="1"{if $amzpro.gtin_exempt} checked="checked"{/if} /> {l s='List without EAN, under my GTIN exemption' mod='amazonmarketplacepro'}</label>
            <p class="help-block">{l s='For your own brand: the EAN is not sent and the product is never matched to an existing Amazon page by EAN, so it gets its own page under your brand. Amazon must have granted your brand a GTIN exemption. To apply it to the whole brand, save with "All products of the same manufacturer" below.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Fulfilled by Amazon (FBA)' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <select name="amzpro_is_fba" class="form-control">
                <option value="0"{if !$amzpro.is_fba} selected="selected"{/if}>{l s='No — I ship it (MFN)' mod='amazonmarketplacepro'}</option>
                <option value="1"{if $amzpro.is_fba} selected="selected"{/if}>{l s='Yes — Amazon ships it (AFN)' mod='amazonmarketplacepro'}</option>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Handling time (days)' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="number" min="0" name="amzpro_lead_time" value="{if $amzpro.lead_time >= 0}{$amzpro.lead_time|escape:'htmlall':'UTF-8'}{/if}" class="form-control" />
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Shipping template' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="text" name="amzpro_shipping_template" value="{$amzpro.shipping_template|escape:'htmlall':'UTF-8'}" class="form-control" />
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Amazon profile' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <select name="amzpro_id_profile" class="form-control">
                <option value="0">{l s='-- The profile of its category --' mod='amazonmarketplacepro'}</option>
                {foreach from=$amzpro_profiles item=prof}
                    <option value="{$prof.id|intval}"{if isset($amzpro.id_profile) && $amzpro.id_profile == $prof.id} selected="selected"{/if}>{$prof.name|escape:'htmlall':'UTF-8'}</option>
                {/foreach}
            </select>
            <p class="help-block">{l s='The product type and attributes this product is created with on Amazon. Needed for a product that is not on Amazon yet.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Size on Amazon' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="text" name="amzpro_amazon_size" value="{if isset($amzpro.amazon_size)}{$amzpro.amazon_size|escape:'htmlall':'UTF-8'}{/if}" class="form-control" maxlength="128" />
            <p class="help-block">{l s='Empty = the size in the Amazon profile.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Model name on Amazon' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <input type="text" name="amzpro_model_name" value="{if isset($amzpro.model_name)}{$amzpro.model_name|escape:'htmlall':'UTF-8'}{/if}" class="form-control" maxlength="200" />
            <p class="help-block">{l s='Empty = the model name in the Amazon profile.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Browse node' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="text" name="amzpro_browse_node" value="{$amzpro.browse_node|escape:'htmlall':'UTF-8'}" class="form-control" />
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Brand override' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="text" name="amzpro_brand" value="{$amzpro.brand|escape:'htmlall':'UTF-8'}" class="form-control" />
            <p class="help-block">{l s='Empty = the product manufacturer.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Manufacturer on Amazon' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="text" name="amzpro_manufacturer" value="{if isset($amzpro.manufacturer)}{$amzpro.manufacturer|escape:'htmlall':'UTF-8'}{/if}" class="form-control" maxlength="128" />
            <p class="help-block">{l s='Empty = not sent.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Title on Amazon' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <input type="text" name="amzpro_amazon_title" value="{if isset($amzpro.amazon_title)}{$amzpro.amazon_title|escape:'htmlall':'UTF-8'}{/if}" class="form-control" maxlength="200" />
            <p class="help-block">{l s='Empty = the product name in the shop. Sent as written, up to 200 characters.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Description on Amazon' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <textarea name="amzpro_amazon_description" class="form-control" rows="6" maxlength="2000">{if isset($amzpro.amazon_description)}{$amzpro.amazon_description|escape:'htmlall':'UTF-8'}{/if}</textarea>
            <p class="help-block">{l s='Empty = the product description in the shop. Up to 2000 characters.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Condition' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <select name="amzpro_condition_type" class="form-control">
                <option value="">{l s='-- Global default --' mod='amazonmarketplacepro'}</option>
                <option value="new_new"{if $amzpro.condition_type == 'new_new'} selected="selected"{/if}>{l s='New' mod='amazonmarketplacepro'}</option>
                <option value="used_like_new"{if $amzpro.condition_type == 'used_like_new'} selected="selected"{/if}>{l s='Used - Like New' mod='amazonmarketplacepro'}</option>
                <option value="used_very_good"{if $amzpro.condition_type == 'used_very_good'} selected="selected"{/if}>{l s='Used - Very Good' mod='amazonmarketplacepro'}</option>
                <option value="used_good"{if $amzpro.condition_type == 'used_good'} selected="selected"{/if}>{l s='Used - Good' mod='amazonmarketplacepro'}</option>
                <option value="used_acceptable"{if $amzpro.condition_type == 'used_acceptable'} selected="selected"{/if}>{l s='Used - Acceptable' mod='amazonmarketplacepro'}</option>
                <option value="collectible_like_new"{if $amzpro.condition_type == 'collectible_like_new'} selected="selected"{/if}>{l s='Collectible - Like New' mod='amazonmarketplacepro'}</option>
                <option value="refurbished_refurbished"{if $amzpro.condition_type == 'refurbished_refurbished'} selected="selected"{/if}>{l s='Refurbished' mod='amazonmarketplacepro'}</option>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Condition note' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <textarea name="amzpro_condition_note" class="form-control" rows="2" maxlength="2000">{$amzpro.condition_note|escape:'htmlall':'UTF-8'}</textarea>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Key product features' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <textarea name="amzpro_bullet_points" class="form-control" rows="5" placeholder="{l s='One bullet point per line (max 5 lines, 500 characters each)' mod='amazonmarketplacepro'}">{$amzpro.bullet_points|escape:'htmlall':'UTF-8'}</textarea>
            <p class="help-block">{l s='Empty = generated from the short description.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='GPSR contact' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <input type="text" name="amzpro_gpsr_contact" value="{$amzpro.gpsr_contact|escape:'htmlall':'UTF-8'}" class="form-control" />
            <p class="help-block">{l s='The manufacturer\'s e-mail address, exactly as registered in Seller Central. Overrides the manufacturer/supplier contact.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='GPSR safety attestation' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <label class="checkbox-inline"><input type="checkbox" name="amzpro_gpsr_safe" value="1"{if !empty($amzpro.gpsr_safe)} checked="checked"{/if} /> {l s='This product needs no warnings or safety information' mod='amazonmarketplacepro'}</label>
            <p class="help-block">{l s='Your own statement to Amazon under the EU product safety regulation. Tick it only when the product can be used safely without warnings or instructions. Sent when the product is created on Amazon.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Gift options' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <label class="checkbox-inline"><input type="checkbox" name="amzpro_gift_option" value="1"{if $amzpro.gift_option} checked="checked"{/if} /> {l s='Offer gift wrap / gift message' mod='amazonmarketplacepro'}</label>
        </div>
    </div>

    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Transparency code' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-4">
            <input type="text" name="amzpro_transparency_code" value="{$amzpro.transparency_code|escape:'htmlall':'UTF-8'}" class="form-control" />
        </div>
    </div>

    {* ── Added marketplaces ── *}
    {if $amzpro_marketplaces}
    <hr />
    <input type="hidden" name="amzpro_mp_present" value="1" />
    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Other Amazon marketplaces' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-9">
            <table class="table" style="max-width:820px;">
                <thead><tr><th>{l s='Marketplace' mod='amazonmarketplacepro'}</th><th>{l s='Offer here' mod='amazonmarketplacepro'}</th><th>{l s='Price' mod='amazonmarketplacepro'}</th><th>{l s='Shipping template' mod='amazonmarketplacepro'}</th></tr></thead>
                <tbody>
                {foreach from=$amzpro_marketplaces item=mp}
                <tr>
                    <td>{$mp.name|escape:'htmlall':'UTF-8'}</td>
                    <td>
                        <select name="amzpro_mp[{$mp.id|escape:'htmlall':'UTF-8'}][send]" class="form-control">
                            <option value="">{if $mp.new_offers_chosen}{l s='Only if already offered there' mod='amazonmarketplacepro'}{else}{l s='Yes, like every product' mod='amazonmarketplacepro'}{/if}</option>
                            <option value="1"{if $mp.send == 1} selected="selected"{/if}>{l s='Yes' mod='amazonmarketplacepro'}</option>
                            <option value="0"{if $mp.send == 0} selected="selected"{/if}>{l s='No' mod='amazonmarketplacepro'}</option>
                        </select>
                    </td>
                    <td><input type="text" name="amzpro_mp[{$mp.id|escape:'htmlall':'UTF-8'}][price]" value="{if $mp.price > 0}{$mp.price|string_format:'%.2f'}{/if}" class="form-control" placeholder="{$mp.currency|escape:'htmlall':'UTF-8'}" style="width:110px;" /></td>
                    <td><input type="text" name="amzpro_mp[{$mp.id|escape:'htmlall':'UTF-8'}][template]" value="{$mp.template|escape:'htmlall':'UTF-8'}" class="form-control" list="amzpro-tpl-{$mp.id|escape:'htmlall':'UTF-8'}" placeholder="{$mp.default_template|escape:'htmlall':'UTF-8'}" />
                        <datalist id="amzpro-tpl-{$mp.id|escape:'htmlall':'UTF-8'}">{foreach from=$mp.templates item=tplname}<option value="{$tplname|escape:'htmlall':'UTF-8'}"></option>{/foreach}</datalist></td>
                </tr>
                {/foreach}
                </tbody>
            </table>
            <p class="help-block">{l s='Price: including VAT, in the currency of the marketplace, sent as entered. Empty = the same price as on your main marketplace. The shipping template is set when the offer is created; empty = the one chosen for the marketplace under Multi-Account.' mod='amazonmarketplacepro'}</p>
        </div>
    </div>
    {/if}

    {* ── Propagation ── *}
    <hr />
    <div class="form-group">
        <label class="control-label col-lg-3">{l s='Propagate these settings to' mod='amazonmarketplacepro'}</label>
        <div class="col-lg-6">
            <select name="amzpro_propagate_scope" class="form-control" style="max-width:320px;">
                <option value="">{l s='-- This product only --' mod='amazonmarketplacepro'}</option>
                <option value="category">{l s='All products in the same default category' mod='amazonmarketplacepro'}</option>
                <option value="manufacturer">{l s='All products of the same manufacturer' mod='amazonmarketplacepro'}</option>
                <option value="supplier">{l s='All products of the same supplier' mod='amazonmarketplacepro'}</option>
                <option value="all">{l s='All active products in the shop' mod='amazonmarketplacepro'}</option>
            </select>
            <p class="help-block">{l s='Applied when you save the product. Identity fields (SKU, ASIN, price, transparency code) are never propagated.' mod='amazonmarketplacepro'}</p>
            <div style="margin-top:6px;">
                {foreach from=$amzpro_propagatable item=field}
                    <label class="checkbox-inline" style="font-weight:normal;">
                        <input type="checkbox" name="amzpro_propagate_fields[]" value="{$field|escape:'htmlall':'UTF-8'}" checked="checked" /> {$field|escape:'htmlall':'UTF-8'}
                    </label>
                {/foreach}
            </div>
        </div>
    </div>
</div>
