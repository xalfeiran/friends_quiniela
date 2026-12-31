export type User = { id: number; name: string; email: string; is_admin: boolean };

export type RoundKind = 'regular' | 'wild_card' | 'divisional' | 'conference' | 'super_bowl';

export type Pool = {
  id: number;
  name: string;
  round_points: Record<RoundKind, number>;
  fee_type: 'none' | 'flat' | 'per_game';
  fee_cents: number;
  round_prize_cents: number;
  manager_name: string | null;
  members_count: number;
  can_manage: boolean;
  is_member?: boolean; // solo en el detalle de una quiniela
  invite_token?: string;
  manager_token?: string | null;
};

export type Team = { id: number; abbreviation: string; name: string; conference: string };

export type Game = {
  id: number;
  round_id: number;
  /** null: por definir */
  away_team: Team | null;
  home_team: Team | null;
  starts_at: string;
  closes_at: string;
  status: 'scheduled' | 'live' | 'final';
  away_score: number | null;
  home_score: number | null;
  winner_team_id: number | null;
  auto_sync: boolean;
  locked: boolean;
};

export type SlipGame = Game & { my_team_id: number | null };
export type Slip = {
  rounds: { id: number; name: string; kind: RoundKind; points: number; games: SlipGame[] }[];
};

export type Balance = {
  owed_cents: number;
  deposited_cents: number;
  debt_cents: number;
  credit_cents: number;
  debt_games: number | null;
};

export type Standing = {
  rank: number;
  user_id: number;
  name: string;
  points: number;
  correct: number;
  games_played: number;
  balance: Balance;
};
export type Winner = { user_id: number; name: string; rank: number; amount_cents: number };
export type Prizes = {
  pot_cents: number;
  unpaid_cents: number;
  covers_rounds: boolean;
  rounds: { round_id: number; name: string; prize_cents: number; complete: boolean; winners: Winner[] }[];
  final: { prize_cents: number; complete: boolean; winners: Winner[] };
};
export type PoolHome = { standings: Standing[]; prizes: Prizes | null; recent_results: (Game & { round_name: string; hits: string[] })[] };

export type Member = { id: number; name: string; email: string; is_manager: boolean; games_played: number; balance: Balance; deposits: { id: number; amount_cents: number; created_at: string }[] };
export type Invitation = { pool_name: string; role: 'manager' | 'participant'; manager_name: string | null };
export type AdminGames = { last_sync: string | null; teams: Team[]; rounds: { id: number; name: string; kind: RoundKind; games: Game[] }[] };
