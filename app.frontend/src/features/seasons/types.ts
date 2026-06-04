export interface SeasonRecord {
  id: string;
  name: string;
  year: number;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;
  created_at: string;
  updated_at: string;
}
