<?php

namespace App\Services\Sunat\Xml;

use App\Models\Empresa;
use App\Models\Venta;
use App\Models\Detalle;
use DateTime;
use DOMDocument;

class SummaryDocumentsXml
{
    /**
     * @param Detalle[] $detalles
     */
    public static function create(Venta $venta, array $detalles, Empresa $empresa, int $correlativo, DateTime $currentDate)
    {
        $sub_total = array_reduce($detalles, function ($acumulador, Detalle $producto) {
            $igv = floatval($producto->porcentaje) / 100.00;
            $sub_total = floatval($producto->cantidad) * (floatval($producto->precio) / ($igv  + 1));
            return $acumulador + $sub_total;
        });

        $impuesto = array_reduce($detalles, function ($acumulador, $producto) {
            $igv = floatval($producto->porcentaje) / 100.00;
            $sub_total = floatval($producto->precio) / ($igv  + 1);
            $impuesto = floatval($producto->cantidad) * ($sub_total * $igv);
            return $acumulador + $impuesto;
        });

        $total = array_reduce($detalles, function ($acumulador, $producto) {
            return $acumulador + floatval($producto->cantidad) * floatval($producto->precio);
        });

        $xml = new DomDocument('1.0', 'utf-8');
        // $xml->standalone         = true;
        $xml->preserveWhiteSpace = false;

        $Invoice = $xml->createElement('SummaryDocuments');
        $Invoice = $xml->appendChild($Invoice);

        /** @var \DOMElement $Invoice */
        $Invoice->setAttribute('xmlns', 'urn:sunat:names:specification:ubl:peru:schema:xsd:SummaryDocuments-1');
        $Invoice->setAttribute('xmlns:sac', 'urn:sunat:names:specification:ubl:peru:schema:xsd:SunatAggregateComponents-1');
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

        $date = new DateTime($venta->fecha . "T" . $venta->hora);

        //Version de UBL 2.0
        $cbc = $xml->createElement('cbc:UBLVersionID', '2.0');
        $cbc = $Invoice->appendChild($cbc);
        $cbc = $xml->createElement('cbc:CustomizationID', '1.1');
        $cbc = $Invoice->appendChild($cbc);
        $cbc = $xml->createElement('cbc:ID', 'RC-' . $currentDate->format('Ymd') . '-' . $correlativo);
        $cbc = $Invoice->appendChild($cbc);
        $cbc = $xml->createElement('cbc:ReferenceDate', $date->format('Y-m-d'));
        $cbc = $Invoice->appendChild($cbc);
        $cbc = $xml->createElement('cbc:IssueDate', $currentDate->format('Y-m-d'));
        $cbc = $Invoice->appendChild($cbc);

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
        $CustomerAssignedAccountID = $xml->createElement('cbc:CustomerAssignedAccountID', $empresa->documento);
        $CustomerAssignedAccountID = $cac_SupplierParty->appendChild($CustomerAssignedAccountID);
        $AdditionalAccountID = $xml->createElement('cbc:AdditionalAccountID', $empresa->codigo);
        $AdditionalAccountID = $cac_SupplierParty->appendChild($AdditionalAccountID);
        $cac_party = $xml->createElement('cac:Party');
        $cac_party = $cac_SupplierParty->appendChild($cac_party);
        $PartyLegalEntity = $xml->createElement('cac:PartyLegalEntity');
        $PartyLegalEntity = $cac_party->appendChild($PartyLegalEntity);
        $cbc = $xml->createElement('cbc:RegistrationName');
        $cbc->appendChild($xml->createCDATASection($empresa->nombreEmpresa));
        $cbc = $PartyLegalEntity->appendChild($cbc);

        // DOCUMENTO ASOCIADO
        $SummaryDocumentsLine = $xml->createElement('sac:SummaryDocumentsLine');
        $SummaryDocumentsLine = $Invoice->appendChild($SummaryDocumentsLine);
        $LineID = $xml->createElement('cbc:LineID', '1');
        $LineID = $SummaryDocumentsLine->appendChild($LineID);
        $DocumentTypeCode = $xml->createElement('cbc:DocumentTypeCode', $venta->codigoVenta);
        $DocumentTypeCode = $SummaryDocumentsLine->appendChild($DocumentTypeCode);
        $ID = $xml->createElement('cbc:ID', $venta->serie . '-' . $venta->numeracion);
        $ID = $SummaryDocumentsLine->appendChild($ID);

        $AccountingCustomerParty = $xml->createElement('cac:AccountingCustomerParty');
        $AccountingCustomerParty = $SummaryDocumentsLine->appendChild($AccountingCustomerParty);
        $CustomerAssignedAccountID = $xml->createElement('cbc:CustomerAssignedAccountID', $venta->documento);
        $CustomerAssignedAccountID = $AccountingCustomerParty->appendChild($CustomerAssignedAccountID);
        $AdditionalAccountID = $xml->createElement('cbc:AdditionalAccountID', $venta->codigoCliente);
        $AdditionalAccountID = $AccountingCustomerParty->appendChild($AdditionalAccountID);

        $Status = $xml->createElement('cac:Status');
        $Status = $SummaryDocumentsLine->appendChild($Status);
        $ConditionCode = $xml->createElement('cbc:ConditionCode', '3');
        $ConditionCode = $Status->appendChild($ConditionCode);

        $TotalAmount = $xml->createElement('sac:TotalAmount', number_format(round($total, 2, PHP_ROUND_HALF_UP), 2, '.', '')); //
        $TotalAmount = $SummaryDocumentsLine->appendChild($TotalAmount);
        /** @var \DOMElement $TotalAmount */
        $TotalAmount->setAttribute('currencyID',  $venta->codiso);

        if ($impuesto > 0) {
            $BillingPayment = $xml->createElement('sac:BillingPayment');
            $cbc = $xml->createElement('cbc:PaidAmount', number_format(round($sub_total, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc->setAttribute('currencyID', $venta->codiso);
            $cbc = $BillingPayment->appendChild($cbc);

            $cbc = $xml->createElement('cbc:InstructionID', '01');
            $cbc = $BillingPayment->appendChild($cbc);

            $BillingPayment = $SummaryDocumentsLine->appendChild($BillingPayment);
        } else {
            $BillingPayment = $xml->createElement('sac:BillingPayment');
            $cbc = $xml->createElement('cbc:PaidAmount', number_format(round($sub_total, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc->setAttribute('currencyID', $venta->codiso);
            $cbc = $BillingPayment->appendChild($cbc);

            $cbc = $xml->createElement('cbc:InstructionID', '02');
            $cbc = $BillingPayment->appendChild($cbc);

            $BillingPayment = $SummaryDocumentsLine->appendChild($BillingPayment);
        }

        $cac_TaxTotal = $xml->createElement('cac:TaxTotal');
        $cac_TaxTotal = $SummaryDocumentsLine->appendChild($cac_TaxTotal);
        $cbc = $xml->createElement('cbc:TaxAmount', number_format(round($impuesto, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
        $cbc->setAttribute('currencyID', $venta->codiso);
        $cbc = $cac_TaxTotal->appendChild($cbc);

        if ($impuesto > 0) {
            $cac_TaxSubtotal = $xml->createElement('cac:TaxSubtotal');
            $cac_TaxSubtotal = $cac_TaxTotal->appendChild($cac_TaxSubtotal);
            $cbc = $xml->createElement('cbc:TaxableAmount', number_format(round($sub_total, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $cac_TaxSubtotal->appendChild($cbc);
            /** @var \DOMElement $cbc */
            $cbc->setAttribute('currencyID', $venta->codiso);
            $cbc = $xml->createElement('cbc:TaxAmount', number_format(round($impuesto, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $cac_TaxSubtotal->appendChild($cbc);
            /** @var \DOMElement $cbc */
            $cbc->setAttribute('currencyID', $venta->codiso);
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
            // $cbc = $xml->createElement('cbc:TaxableAmount', number_format(round($sub_total, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            // $cbc = $cac_TaxSubtotal->appendChild($cbc);
            // $cbc->setAttribute('currencyID', $venta->codiso);
            $cbc = $xml->createElement('cbc:TaxAmount', number_format(round($impuesto, 2, PHP_ROUND_HALF_UP), 2, '.', ''));
            $cbc = $cac_TaxSubtotal->appendChild($cbc);
            /** @var \DOMElement $cbc */
            $cbc->setAttribute('currencyID', $venta->codiso);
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
        }

        $xml->formatOutput = true;

        return $xml;
    }
}
