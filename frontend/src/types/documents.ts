export type DocumentCategory =
  | 'receipt'
  | 'bank_statement'
  | 'loan_agreement'
  | 'lease_agreement'
  | 'gold_pawn_ticket'
  | 'insurance_policy'
  | 'tax_document'
  | 'vehicle_service_invoice'
  | 'warranty'
  | 'income_payslip'
  | 'other';

export type AttachableEntityType =
  | 'transaction'
  | 'account_reconciliation'
  | 'liability'
  | 'pawn_pledge'
  | 'pawn_renewal'
  | 'asset'
  | 'vehicle'
  | 'vehicle_service_record'
  | 'income_record';

export interface DocumentTagItem {
  id: number;
  name: string;
  slug: string;
  color_token?: string | null;
}

export interface FinancialDocumentItem {
  id: number;
  public_uuid: string;
  title: string;
  document_category: DocumentCategory;
  original_filename: string;
  detected_mime_type: string;
  file_size_bytes: number;
  sha256_checksum: string;
  document_date: string | null;
  expires_at: string | null;
  reference_number: string | null;
  notes: string | null;
  is_archived: boolean;
  attachments_count?: number;
  tags?: DocumentTagItem[];
  created_at: string;
}

export interface DocumentStorageUsage {
  used_bytes: number;
  quota_bytes: number;
  usage_percent: number;
  document_count: number;
}

export interface DocumentSearchFilters {
  search?: string;
  document_category?: string;
  expiration_status?: string;
  unattached_only?: boolean;
  page?: number;
}

export const DOCUMENT_CATEGORY_OPTIONS: { value: DocumentCategory; label: string }[] = [
  { value: 'receipt', label: 'Receipt' },
  { value: 'bank_statement', label: 'Bank Statement' },
  { value: 'loan_agreement', label: 'Loan Agreement' },
  { value: 'lease_agreement', label: 'Lease Agreement' },
  { value: 'gold_pawn_ticket', label: 'Gold Pawn Ticket' },
  { value: 'insurance_policy', label: 'Insurance Policy' },
  { value: 'tax_document', label: 'Tax Document' },
  { value: 'vehicle_service_invoice', label: 'Vehicle Service Invoice' },
  { value: 'warranty', label: 'Warranty' },
  { value: 'income_payslip', label: 'Income Payslip' },
  { value: 'other', label: 'Other' },
];
