<?php

namespace App\Services\Sunat\Xml;

use DateTime;
use DOMDocument;
use App\Models\Empresa;
use App\Models\Venta;

class VoidedDocumentsXml
{
    public static function create(Venta $venta, Empresa $empresa, int $correlativo, DateTime $currentDate)
    {
        $xml = new DomDocument('1.0', 'utf-8');
        // $xml->standalone         = true;
        $xml->preserveWhiteSpace = false;

        $Invoice = $xml->createElement('VoidedDocuments');
        $Invoice = $xml->appendChild($Invoice);

        /** @var \DOMElement $Invoice */
        $Invoice->setAttribute('xmlns', 'urn:sunat:names:specification:ubl:peru:schema:xsd:VoidedDocuments-1');
        $Invoice->setAttribute('xmlns:ds', 'http://www.w3.org/2000/09/xmldsig#');
        $Invoice->setAttribute('xmlns:sac', 'urn:sunat:names:specification:ubl:peru:schema:xsd:SunatAggregateComponents-1');
        $Invoice->setAttribute('xmlns:ext', 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2');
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
        $cbc = $xml->createElement('cbc:CustomizationID', '1.0');
        $cbc = $Invoice->appendChild($cbc);
        $cbc = $xml->createElement('cbc:ID', 'RA-' . $currentDate->format('Ymd') . '-' . $correlativo);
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
        $cbc->appendChild($xml->createCDATASection($empresa->razonSocial));
        $cbc = $PartyLegalEntity->appendChild($cbc);

        // DOCUMENTO ASOCIADO
        $VoidedDocumentsLine = $xml->createElement('sac:VoidedDocumentsLine');
        $VoidedDocumentsLine = $Invoice->appendChild($VoidedDocumentsLine);
        $LineID = $xml->createElement('cbc:LineID', '1');
        $LineID = $VoidedDocumentsLine->appendChild($LineID);
        $DocumentTypeCode = $xml->createElement('cbc:DocumentTypeCode', $venta->codigoVenta);
        $DocumentTypeCode = $VoidedDocumentsLine->appendChild($DocumentTypeCode);
        $DocumentSerialID = $xml->createElement('sac:DocumentSerialID', $venta->serie);
        $DocumentSerialID = $VoidedDocumentsLine->appendChild($DocumentSerialID);
        $DocumentNumberID = $xml->createElement('sac:DocumentNumberID', $venta->numeracion);
        $DocumentNumberID = $VoidedDocumentsLine->appendChild($DocumentNumberID);
        $VoidReasonDescription = $xml->createElement('sac:VoidReasonDescription');
        $VoidReasonDescription->appendChild($xml->createCDATASection("ERROR EN EL SISTEMA"));
        $VoidReasonDescription = $VoidedDocumentsLine->appendChild($VoidReasonDescription);

        $xml->formatOutput = true;

        return $xml;
    }
}
