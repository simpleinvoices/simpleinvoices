
			<tr>
				<td class="tbl1 col1" ><b>{{ $LANG['quantity_short'] ?? '' }}</b></td>
				<td colspan="3" class="tbl1 col1" ><b>{{ $LANG['item'] ?? '' }}</b></td>
				<td class="tbl1 col1" ><b>{{ $LANG['unit_cost'] ?? '' }}</b></td>
				<td class="tbl1 col1" align="right"><b>{{ $LANG['price'] ?? '' }}</b></td>
			</tr>

	
	@foreach(($invoiceItems ?? []) as $invoiceItem)
			<tr>
				<td>{!! siLocal::number_trim($invoiceItem['quantity'] ?? '') !!}</td>
				<td colspan="3">{!! outhtml($invoiceItem['product']['description'] ?? '') !!}</td>
				<td>{!! CurrencySignHelper::formatInvoice($invoiceItem['unit_price'] ?? 0, $invoice, $preference) !!}</td>
				<td align="right">{!! CurrencySignHelper::formatInvoice($invoiceItem['gross_total'] ?? 0, $invoice, $preference) !!}</td>
			</tr>
			@if(($invoiceItem['description'] ?? null) != null)
				<tr >
					<td ></td>
					<td colspan="5">{{ $LANG['description'] ?? '' }}: {!! outhtml($invoiceItem['description'] ?? '') !!}</td>
				</tr>
			@endif
			
			<tr>
                <td class="tbl1-left"></td>
				<td class="tbl1-right" colspan="5">
                    <table width="100%">
                        <tr>

					{!! blade_inv_itemised_cf(['label' => $customFieldLabels['product_cf1'], 'field' => $invoiceItem['product']['custom_field1']]) !!}
					{!! blade_inv_itemised_cf(['label' => $customFieldLabels['product_cf2'], 'field' => $invoiceItem['product']['custom_field2']]) !!}
					{!! blade_inv_itemised_cf(['label' => $customFieldLabels['product_cf3'], 'field' => $invoiceItem['product']['custom_field3']]) !!}
					{!! blade_inv_itemised_cf(['label' => $customFieldLabels['product_cf4'], 'field' => $invoiceItem['product']['custom_field4']]) !!}

                        </tr>
                    </table>
                </td>
			</tr>
	
	@endforeach

	@if(!empty($invoice['note']))

		<tr>
			<td class="tbl1-left tbl1-right" colspan="6"><br /></td>
		</tr>
		<tr>
			<td class="tbl1-left tbl1-right" colspan="6" align="left"><b>{{ $LANG['notes'] ?? '' }}:</b></td>
		</tr>
		<tr>
			<td class="tbl1-left tbl1-right" colspan="6">{!! outhtml($invoice['note'] ?? '') !!}</td>
		</tr>
	@endif
	
		<tr class="tbl1-left tbl1-right">
			<td class="tbl1-left tbl1-right" colspan="6" ><br /></td>
		</tr>
