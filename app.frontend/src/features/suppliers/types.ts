/**
 * An agro-dealer: the company (SFFRFM) behind one or more selling points.
 * The server calls it a supplier, as FISP does.
 */
export interface SupplierSellingPointRef {
  id: string;
  shop_code: string;
  shop_name: string;
  user: { id: string; name: string } | null;
}

export interface SupplierRecord {
  id: string;
  code: string;
  name: string;
  is_active: boolean;
  selling_points_count?: number;
  selling_points?: SupplierSellingPointRef[];
  created_at: string;
  updated_at: string;
}

/** What a selling point carries about its agro-dealers. */
export interface SupplierRef {
  id: string;
  code: string;
  name: string;
}
