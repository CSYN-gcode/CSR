<?php

namespace App\Services;

class CsrDocumentLookupService
{
    /**
     * All documents that can be selected as a CSR Document No.
     * Each entry: ['document_no' => string, 'title' => string, 'rev_no' => string]
     *
     * TODO: Replace this body with the lookup from the external document server.
     *       Keep the same return shape; find() and CsrDocumentController depend on it.
     *
     * @return array
     */
    public function all()
    {
        return [
            ['document_no' => 'CSR-TS-0001',  'title' => 'TS Customer Quality Requirements',    'rev_no' => '1'],
            ['document_no' => 'CSR-CN-0002',  'title' => 'CN Packaging and Labeling Standard',  'rev_no' => '1A'],
            ['document_no' => 'CSR-PPD-0003', 'title' => 'PPD Process Change Notification',     'rev_no' => 'AA'],
            ['document_no' => 'CSR-YF-0004',  'title' => 'YF Material Traceability Guideline',  'rev_no' => '3'],
            ['document_no' => 'CSR-TS-0005',  'title' => 'TS Special Characteristics Control',  'rev_no' => '2B'],
        ];
    }

    /**
     * Single document by Document No., or null when it does not exist.
     *
     * @param  string|null  $documentNo
     * @return array|null
     */
    public function find($documentNo)
    {
        foreach ($this->all() as $document) {
            if ($document['document_no'] === $documentNo) {
                return $document;
            }
        }

        return null;
    }
}
