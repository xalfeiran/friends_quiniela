import { useState, type ReactNode } from 'react';
import { money } from './money';
import type { Balance, Game, Team } from './types';

export const kickoff = (iso: string) =>
  new Intl.DateTimeFormat('es-MX', { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }).format(new Date(iso));

/** "vie, 15 ene": el último día para elegir. closes_at es la medianoche con la que ese día termina. */
export const lastDay = (closesAt: string) =>
  new Intl.DateTimeFormat('es-MX', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'America/Mexico_City' }).format(new Date(Date.parse(closesAt) - 60_000));

export function ErrorText({ error }: { error: Error | null }) {
  return error ? <p role="alert" className="font-semibold text-miss">{error.message}</p> : null;
}

/** Estado de carga o error de una consulta. */
export function Pending({ error }: { error: Error | null }) {
  return <div className="py-10">{error ? <ErrorText error={error} /> : <p className="text-muted">Cargando…</p>}</div>;
}

export function Labeled({ label, hint, children }: { label: string; hint?: string; children: ReactNode }) {
  return (
    <label className="block">
      <span className="mb-1 block font-semibold">{label}</span>
      {children}
      {hint && <span className="mt-1 block text-sm text-muted">{hint}</span>}
    </label>
  );
}

export const gamesCount = (n: number) => (n === 1 ? '1 partido' : `${n} partidos`);

/** "Debe $100 (2 partidos)", "Al corriente" o "A favor $50". */
export function BalanceText({ balance }: { balance: Balance }) {
  if (balance.debt_cents > 0) {
    return <span className="font-semibold text-miss"><span className="whitespace-nowrap">Debe {money(balance.debt_cents)}</span>{balance.debt_games !== null && <> <span className="whitespace-nowrap">({gamesCount(balance.debt_games)})</span></>}</span>;
  }
  return <span className="text-turf">{balance.credit_cents > 0 ? `A favor ${money(balance.credit_cents)}` : 'Al corriente'}</span>;
}

export function CopyLink({ token, label }: { token: string; label: string }) {
  const [copied, setCopied] = useState(false);
  const url = `${location.origin}/invitacion/${token}`;
  return (
    <div className="flex flex-wrap gap-2">
      <input className="field min-w-0 flex-1 basis-60" readOnly value={url} aria-label={label} onFocus={(e) => e.target.select()} />
      <button
        className="btn"
        onClick={async () => {
          await navigator.clipboard.writeText(url);
          setCopied(true);
          setTimeout(() => setCopied(false), 2000);
        }}
      >
        <span aria-live="polite">{copied ? 'Link copiado' : 'Copiar link'}</span>
      </button>
    </div>
  );
}

type FieldProps = {
  game: Game;
  picked?: number | null;
  onPick?: (teamId: number) => void;
};

/** Un partido como cancha: cada equipo es una zona de anotación y tu elección la pinta. */
export function Field({ game, picked, onPick }: FieldProps) {
  const side = (team: Team | null, score: number | null, home: boolean) => {
    const isPicked = team !== null && picked === team.id;
    const won = team !== null && game.winner_team_id === team.id;
    const color = isPicked ? 'bg-flag' : 'bg-white';
    const content = (
      <span className={`flex h-full w-full items-center justify-between gap-2 px-3 py-2 ${home ? 'flex-row-reverse text-right' : 'text-left'}`}>
        <span className="min-w-0">
          <span className="block text-2xl leading-none font-bold" style={{ fontStretch: '80%' }}>{team?.abbreviation ?? 'TBD'}</span>
          <span className="mt-1 block truncate text-sm">{team ? team.name.split(' ').at(-1) : 'Por definir'}</span>
          {won && <span className="block text-sm font-bold text-turf">Ganó</span>}
        </span>
        {score !== null && <span className={`text-3xl tabular-nums ${won ? 'font-bold' : 'text-muted'}`}>{score}</span>}
      </span>
    );
    const base = `min-w-0 flex-1 ${color} ${home ? 'rounded-r-md' : 'rounded-l-md'}`;
    return onPick && team ? (
      <button type="button" className={`${base} hover:bg-flag/40 ${isPicked ? 'hover:bg-flag' : ''}`} aria-pressed={isPicked} aria-label={`Gana ${team.name}`} onClick={() => onPick(team.id)}>
        {content}
      </button>
    ) : (
      <div className={base}>{content}</div>
    );
  };

  return (
    <div className="flex min-h-20 rounded-md border-2 border-turf bg-turf">
      {side(game.away_team, game.away_score, false)}
      <div className="midfield w-10 sm:w-24" aria-hidden />
      {side(game.home_team, game.home_score, true)}
    </div>
  );
}
