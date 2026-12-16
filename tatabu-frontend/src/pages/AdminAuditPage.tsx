import { useQuery } from '@tanstack/react-query'
import { ScrollText } from 'lucide-react'
import { auditText, formatWhen } from '@/components/admin/billing'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { api } from '@/lib/api'
import { getAdminBillingCopy } from '@/lib/i18n/adminBillingCopy'
import { getCommonCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'

export function AdminAuditPage() {
  const { lang } = usePublicLang()
  const t = getAdminBillingCopy(lang)
  const common = getCommonCopy(lang)
  const audit = useQuery({ queryKey: ['admin-audit'], queryFn: () => api.adminAudit() })

  return (
    <div className="min-w-0 space-y-5">
      <div className="flex items-start gap-2">
        <ScrollText className="mt-1 size-5 shrink-0 text-[var(--color-primary)]" />
        <div>
          <h1 className="text-xl font-bold sm:text-2xl">{t.auditTitle}</h1>
          <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{t.auditDesc}</p>
        </div>
      </div>

      {audit.isLoading ? <p className="text-sm text-[var(--color-muted-foreground)]">{common.loading}</p> : null}
      {audit.isError ? <p className="text-sm text-rose-700">{audit.error.message}</p> : null}

      <div className="rounded-xl border bg-white">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{t.when}</TableHead>
              <TableHead>{t.actor}</TableHead>
              <TableHead>{t.account}</TableHead>
              <TableHead>{t.auditAction}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {audit.data?.data.length ? (
              audit.data.data.map((entry) => (
                <TableRow key={entry.id}>
                  <TableCell className="whitespace-nowrap">{formatWhen(entry.created_at)}</TableCell>
                  <TableCell>{entry.actor_name}</TableCell>
                  <TableCell>{entry.subject_name || t.system}</TableCell>
                  <TableCell>{auditText(entry.action, t, lang)}</TableCell>
                </TableRow>
              ))
            ) : (
              <TableRow>
                <TableCell colSpan={4} className="text-center text-[var(--color-muted-foreground)]">
                  {audit.isLoading ? common.loading : t.noAudit}
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>
      </div>
    </div>
  )
}
