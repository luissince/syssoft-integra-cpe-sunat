<?php

namespace App\Helpers;

use App\Models\Empresa;
use App\Models\Sucursal;
use App\Models\Venta;
use App\Models\Detalle;
use App\Models\FormaPago;
use App\Src\NumberLleters;
use App\Src\Util;
use DateTime;
use DOMDocument;

class XmlGenerator
{

    public static function generateCreditoNoteXml($notaDeCredito, array $detalles, $empresa, $sucursal): DOMDocument
    {
        $subTotal = array_reduce($detalles, function ($acumulador, $producto) {
            $igv = floatval($producto->porcentaje) / 100.00;
            $subTotal = floatval($producto->cantidad) * (floatval($producto->precio) / ($igv  + 1));
            return $acumulador + $subTotal;
        });

        $impuesto = array_reduce($detalles, function ($acumulador, $producto) {
            $igv = floatval($producto->porcentaje) / 100.00;
            $subTotal = floatval($producto->precio) / ($igv  + 1);
            $impuesto = floatval($producto->cantidad) * ($subTotal * $igv);
            return $acumulador + $impuesto;
        });

        $total = array_reduce($detalles, function ($acumulador, $producto) {
            return $acumulador + floatval($producto->cantidad) * floatval($producto->precio);
        });

        $xml = new DOMDocument('1.0', 'utf-8');
        // $xml->standalone         = true;
        $xml->preserveWhiteSpace = false;

        $Invoice = $xml->createElement('CreditNote');
        $Invoice = $xml->appendChild($Invoice);

        $Invoice->setAttribute('xmlns', 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2');
        $Invoice->setAttribute('xmlns:ext', 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2');
        $Invoice->setAttribute('xmlns:ds', 'http://www.w3.org/2000/09/xmldsig#');
        $Invoice->setAttribute('xmlns:cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $Invoice->setAttribute('xmlns:cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');

        $UBLExtension = $xml->createElement('ext:UBLExtensions');
        $UBLExtension = $Invoice->appendChild($UBLExtension);

        $ext = $xml->createElement('ext:UBLExtension');
        $ext = $UBLExtension->appendChild($ext);
        $contents = $xml->createElement('ext:ExtensionContent', ' ');
        $contents = $ext->appendChild($contents);

        $date = new DateTime($notaDeCredito->fecha . "T" . $notaDeCredito->hora);

        //Version de UBL 2.1
        $cbc = $xml->createElement('cbc:UBLVersionID', '2.1');
        $cbc = $Invoice->appendChild($cbc);
        $cbc = $xml->createElement('cbc:CustomizationID', '2.0');
        $cbc = $Invoice->appendChild($cbc);
        $cbc = $xml->createElement('cbc:ID', $notaDeCredito->serie . '-' . $notaDeCredito->numeracion);  // numero de factura
        $cbc = $Invoice->appendChild($cbc);
        $cbc = $xml->createElement('cbc:IssueDate', $date->format('Y-m-d'));   // fecha de emision
        $cbc = $Invoice->appendChild($cbc);
        $cbc = $xml->createElement('cbc:IssueTime', $date->format('H:i:s'));   // hora de emision
        $cbc = $Invoice->appendChild($cbc);
        $cbc = $xml->createElement('cbc:Note');
        $cbc->appendChild($xml->createCDATASection(NumberLleters::getResult(round($total, 2, PHP_ROUND_HALF_UP),  $notaDeCredito->moneda)));
        $cbc = $Invoice->appendChild($cbc);
        $cbc->setAttribute('languageLocaleID', "1000");
        $cbc = $xml->createElement('cbc:DocumentCurrencyCode', $notaDeCredito->codiso);
        $cbc = $Invoice->appendChild($cbc);

        //MOTIVO ANULACION
        $DiscrepancyResponse = $xml->createElement('cac:DiscrepancyResponse');
        $DiscrepancyResponse = $Invoice->appendChild($DiscrepancyResponse);
        $cbc = $xml->createElement('cbc:ReferenceID', $notaDeCredito->serieReferencia . '-' . $notaDeCredito->numeracionReferencia);
        $cbc = $DiscrepancyResponse->appendChild($cbc);
        $cbc = $xml->createElement('cbc:ResponseCode', $notaDeCredito->codigoAnulacion);
        $cbc = $DiscrepancyResponse->appendChild($cbc);
        $cbc = $xml->createElement('cbc:Description', $notaDeCredito->motivoAnulacion);
        $cbc = $DiscrepancyResponse->appendChild($cbc);

        //DOCUMENTO REFERENCIA
        $BillingReference = $xml->createElement('cac:BillingReference');
        $BillingReference = $Invoice->appendChild($BillingReference);
        $IvReference = $xml->createElement('cac:InvoiceDocumentReference');
        $IvReference = $BillingReference->appendChild($IvReference);
        $cbc = $xml->createElement('cbc:ID', $notaDeCredito->serieReferencia . '-' . $notaDeCredito->numeracionReferencia);
        $cbc = $IvReference->appendChild($cbc);
        $cbc = $xml->createElement('cbc:DocumentTypeCode', $notaDeCredito->codigoAlterno);
        $cbc = $IvReference->appendChild($cbc);

        // DATOS DE FIRMA
        $cac_signature = $xml->createElement('cac:Signature');
        $cac_signature = $Invoice->appendChild($cac_signature);
        $cbc = $xml->createElement('cbc:ID',  $empresa->documento);
        $cbc = $cac_signature->appendChild($cbc);
        $cac_signatory = $xml->createElement('cac:SignatoryParty');
        $cac_signatory = $cac_signature->appendChild($cac_signatory);
        $cac = $xml->createElement('cac:PartyIdentification');
        $cac = $cac_signatory->appendChild($cac);
        $cbc = $xml->createElement('cbc:ID',  $empresa->documento);
        $cbc = $cac->appendChild($cbc);
        $cac = $xml->createElement('cac:PartyName');
        $cac = $cac_signatory->appendChild($cac);
        $cbc = $xml->createElement('cbc:Name');
        $cbc->appendChild($xml->createCDATASection($empresa->razonSocial));
        $cbc = $cac->appendChild($cbc);
        $cac = $xml->createElement('cac:ExternalReference');
        $cac_digital = $xml->createElement('cac:DigitalSignatureAttachment');
        $cac_digital = $cac_signature->appendChild($cac_digital);
        $cac = $cac_digital->appendChild($cac);
        $cbc = $xml->createElement('cbc:URI', '#SysSoftIntegra');
        $cbc = $cac->appendChild($cbc);

        // DATOS EMISOR
        $cac_SupplierParty = $xml->createElement('cac:AccountingSupplierParty');
        $cac_SupplierParty = $Invoice->appendChild($cac_SupplierParty);
        $cac_party = $xml->createElement('cac:Party');
        $cac_party = $cac_SupplierParty->appendChild($cac_party);
        $PartyIdentification = $xml->createElement('cac:PartyIdentification');
        $PartyIdentification = $cac_party->appendChild($PartyIdentification);
        $cbc = $xml->createElement('cbc:ID', $empresa->documento);
        $cbc->setAttribute('schemeID', "6");
        $cbc = $PartyIdentification->appendChild($cbc);
        $PartyName = $xml->createElement('cac:PartyName');
        $PartyName = $cac_party->appendChild($PartyName);
        $cbc = $xml->createElement('cbc:Name');
        $cbc->appendChild($xml->createCDATASection($empresa->nombreEmpresa));
        $cbc = $PartyName->appendChild($cbc);
        $PartyLegalEntity = $xml->createElement('cac:PartyLegalEntity');
        $PartyLegalEntity = $cac_party->appendChild($PartyLegalEntity);
        $cbc = $xml->createElement('cbc:RegistrationName');
        $cbc->appendChild($xml->createCDATASection($empresa->RazonSocial));
        $cbc = $PartyLegalEntity->appendChild($cbc);
        $RegistrationAddress = $xml->createElement('cac:RegistrationAddress');
        $RegistrationAddress = $PartyLegalEntity->appendChild($RegistrationAddress);
        $cbc = $xml->createElement('cbc:ID', $empresa->ubigeo);
        $cbc = $RegistrationAddress->appendChild($cbc);
        $cbc = $xml->createElement('cbc:AddressTypeCode', "0000");
        $cbc = $RegistrationAddress->appendChild($cbc);
        $cbc = $xml->createElement('cbc:CityName', $empresa->provincia);
        $cbc = $RegistrationAddress->appendChild($cbc);
        $cbc = $xml->createElement('cbc:CountrySubentity', $empresa->departamento);
        $cbc = $RegistrationAddress->appendChild($cbc);
        $cbc = $xml->createElement('cbc:District', $empresa->distrito);
        $cbc = $RegistrationAddress->appendChild($cbc);
        $AddressLine = $xml->createElement('cac:AddressLine');
        $AddressLine = $RegistrationAddress->appendChild($AddressLine);
        $cbc = $xml->createElement('cbc:Line');
        $cbc->appendChild($xml->createCDATASection($empresa->direccion));
        $cbc = $AddressLine->appendChild($cbc);
        $CountryLine = $xml->createElement('cac:Country');
        $CountryLine = $RegistrationAddress->appendChild($CountryLine);
        $cbc = $xml->createElement('cbc:IdentificationCode', "PE");
        $cbc = $CountryLine->appendChild($cbc);

        // DATOS DEL CLIENTE
        $cac_CustomerParty = $xml->createElement('cac:AccountingCustomerParty');
        $cac_CustomerParty = $Invoice->appendChild($cac_CustomerParty);
        $cac_party = $xml->createElement('cac:Party');
        $cac_party = $cac_CustomerParty->appendChild($cac_party);
        $PartyIdentification = $xml->createElement('cac:PartyIdentification');
        $PartyIdentification = $cac_party->appendChild($PartyIdentification);
        $cbc = $xml->createElement('cbc:ID', $notaDeCredito->documento);
        $cbc->setAttribute('schemeID', $notaDeCredito->codigoCliente);
        $cbc = $PartyIdentification->appendChild($cbc);
        $PartyLegalEntity = $xml->createElement('cac:PartyLegalEntity');
        $PartyLegalEntity = $cac_party->appendChild($PartyLegalEntity);
        $cbc = $xml->createElement('cbc:RegistrationName');
        $cbc->appendChild($xml->createCDATASection($notaDeCredito->informacion));
        $cbc = $PartyLegalEntity->appendChild($cbc);

        // TOTALES 
        $cac_TaxTotal = $xml->createElement('cac:TaxTotal');
        $cac_TaxTotal = $Invoice->appendChild($cac_TaxTotal);
        $cbc = $xml->createElement('cbc:TaxAmount', number_format(round($impuesto, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
        $cbc->setAttribute('currencyID', $notaDeCredito->codiso);
        $cbc = $cac_TaxTotal->appendChild($cbc);

        if ($impuesto > 0) {
            $cac_TaxSubtotal = $xml->createElement('cac:TaxSubtotal');
            $cac_TaxSubtotal = $cac_TaxTotal->appendChild($cac_TaxSubtotal);
            $cbc = $xml->createElement('cbc:TaxableAmount', number_format(round($subTotal, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $cac_TaxSubtotal->appendChild($cbc);
            $cbc->setAttribute('currencyID', $notaDeCredito->codiso);
            $cbc = $xml->createElement('cbc:TaxAmount', number_format(round($impuesto, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $cac_TaxSubtotal->appendChild($cbc);
            $cbc->setAttribute('currencyID', $notaDeCredito->codiso);
            $cac_TaxCategory = $xml->createElement('cac:TaxCategory');
            $cac_TaxCategory = $cac_TaxSubtotal->appendChild($cac_TaxCategory);
            $cac_TaxScheme = $xml->createElement('cac:TaxScheme');
            $cac_TaxScheme = $cac_TaxCategory->appendChild($cac_TaxScheme);
            $cbc = $xml->createElement('cbc:ID', '1000');
            $cbc = $cac_TaxScheme->appendChild($cbc);
            $cbc = $xml->createElement('cbc:Name', 'IGV');
            $cbc = $cac_TaxScheme->appendChild($cbc);
            $cbc = $xml->createElement('cbc:TaxTypeCode', 'VAT');
            $cbc = $cac_TaxScheme->appendChild($cbc);
        } else {
            $cac_TaxSubtotal = $xml->createElement('cac:TaxSubtotal');
            $cac_TaxSubtotal = $cac_TaxTotal->appendChild($cac_TaxSubtotal);
            $cbc = $xml->createElement('cbc:TaxableAmount', number_format(round($subTotal, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $cac_TaxSubtotal->appendChild($cbc);
            $cbc->setAttribute('currencyID', $notaDeCredito->codiso);
            $cbc = $xml->createElement('cbc:TaxAmount', number_format(round($impuesto, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $cac_TaxSubtotal->appendChild($cbc);
            $cbc->setAttribute('currencyID', $notaDeCredito->codiso);
            $cac_TaxCategory = $xml->createElement('cac:TaxCategory');
            $cac_TaxCategory = $cac_TaxSubtotal->appendChild($cac_TaxCategory);
            $cac_TaxScheme = $xml->createElement('cac:TaxScheme');
            $cac_TaxScheme = $cac_TaxCategory->appendChild($cac_TaxScheme);
            $cbc = $xml->createElement('cbc:ID', '9997');
            $cbc = $cac_TaxScheme->appendChild($cbc);
            $cbc = $xml->createElement('cbc:Name', 'EXO');
            $cbc = $cac_TaxScheme->appendChild($cbc);
            $cbc = $xml->createElement('cbc:TaxTypeCode', 'VAT');
            $cbc = $cac_TaxScheme->appendChild($cbc);
        }

        // LEGAL MONETARY TOTAL  
        $cac_LegalMonetaryTotal = $xml->createElement('cac:LegalMonetaryTotal');
        $cac_LegalMonetaryTotal = $Invoice->appendChild($cac_LegalMonetaryTotal);
        $cbc = $xml->createElement('cbc:PayableAmount', number_format(round($total, 2, PHP_ROUND_HALF_UP), 2, '.', '')); //
        $cbc = $cac_LegalMonetaryTotal->appendChild($cbc);
        $cbc->setAttribute('currencyID', $notaDeCredito->codiso);

        $idlinea = 0;
        foreach ($detalles as $detalle) {
            $idlinea++;
            $cantidad = $detalle->cantidad;
            $impuesto = $detalle->porcentaje;
            $precioVenta = $detalle->precio;
            $igv = $impuesto / 100.00;

            $precioBruto = $precioVenta / ($igv + 1);
            $impuestoGenerado = $precioBruto * $igv;

            $impuestoTotal = $impuestoGenerado * $cantidad;
            $importeBrutoTotal = $precioBruto * $cantidad;

            $importeNeto = $precioBruto + $impuestoGenerado;

            $InvoiceLine = $xml->createElement('cac:CreditNoteLine');
            $InvoiceLine = $Invoice->appendChild($InvoiceLine);
            $cbc = $xml->createElement('cbc:ID', $idlinea);
            $cbc = $InvoiceLine->appendChild($cbc);
            $cbc = $xml->createElement('cbc:CreditedQuantity', number_format(round($cantidad, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $InvoiceLine->appendChild($cbc);
            $cbc->setAttribute('unitCode', $detalle->codigoMedida);
            $cbc = $xml->createElement('cbc:LineExtensionAmount', number_format(round($importeBrutoTotal, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $InvoiceLine->appendChild($cbc);
            $cbc->setAttribute('currencyID', $notaDeCredito->codiso);
            $pricing = $xml->createElement('cac:PricingReference');
            $pricing = $InvoiceLine->appendChild($pricing);
            $cac = $xml->createElement('cac:AlternativeConditionPrice');
            $cac = $pricing->appendChild($cac);
            $cbc = $xml->createElement('cbc:PriceAmount', number_format(round($importeNeto, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $cac->appendChild($cbc);
            $cbc->setAttribute('currencyID', $notaDeCredito->codiso);
            $cbc = $xml->createElement('cbc:PriceTypeCode', '01');
            $cbc = $cac->appendChild($cbc);

            $taxtotal = $xml->createElement('cac:TaxTotal');
            $taxtotal = $InvoiceLine->appendChild($taxtotal);
            $cbc = $xml->createElement('cbc:TaxAmount', number_format(round($impuestoTotal, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $taxtotal->appendChild($cbc);
            $cbc->setAttribute('currencyID', $notaDeCredito->codiso);
            $taxtsubtotal = $xml->createElement('cac:TaxSubtotal');
            $taxtsubtotal = $taxtotal->appendChild($taxtsubtotal);
            $cbc = $xml->createElement('cbc:TaxableAmount', number_format(round($importeBrutoTotal, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $taxtsubtotal->appendChild($cbc);
            $cbc->setAttribute('currencyID', $notaDeCredito->codiso);
            $cbc = $xml->createElement('cbc:TaxAmount', number_format(round($impuestoTotal, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $taxtsubtotal->appendChild($cbc);
            $cbc->setAttribute('currencyID',  $notaDeCredito->codiso);
            $taxtcategory = $xml->createElement('cac:TaxCategory');
            $taxtcategory = $taxtsubtotal->appendChild($taxtcategory);
            $cbc = $xml->createElement('cbc:Percent', round($impuesto, 0, PHP_ROUND_HALF_UP));
            $cbc = $taxtcategory->appendChild($cbc);
            $cbc = $xml->createElement('cbc:TaxExemptionReasonCode', $detalle->codigo);
            $cbc = $taxtcategory->appendChild($cbc);


            if ($detalle->codigo == '10') {
                $igvcod = 'VAT';
                $igvnum = '1000';
                $igvname = 'IGV';
            } else {
                $igvcod = 'VAT';
                $igvnum = '9997';
                $igvname = 'EXO';
            }

            $taxscheme = $xml->createElement('cac:TaxScheme');
            $taxscheme = $taxtcategory->appendChild($taxscheme);
            $cbc = $xml->createElement('cbc:ID', $igvnum);
            $cbc = $taxscheme->appendChild($cbc);
            $cbc = $xml->createElement('cbc:Name', $igvname);
            $cbc = $taxscheme->appendChild($cbc);
            $cbc = $xml->createElement('cbc:TaxTypeCode', $igvcod);
            $cbc = $taxscheme->appendChild($cbc);

            $item = $xml->createElement('cac:Item');
            $item = $InvoiceLine->appendChild($item);
            $cbc = $xml->createElement('cbc:Description');
            $cbc->appendChild($xml->createCDATASection($detalle->producto));
            $cbc = $item->appendChild($cbc);
            $price = $xml->createElement('cac:Price');
            $price = $InvoiceLine->appendChild($price);
            $cbc = $xml->createElement('cbc:PriceAmount', number_format(round($precioBruto, 4, PHP_ROUND_HALF_UP), 4, '.', ''));
            $cbc = $price->appendChild($cbc);
            $cbc->setAttribute('currencyID', $notaDeCredito->codiso);
        }

        //CREAR ARCHIVO
        $xml->formatOutput = true;

        return $xml;
    }
}
