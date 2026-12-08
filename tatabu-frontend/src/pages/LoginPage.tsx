import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { api, completeAuth } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { BrandLogo } from '@/components/BrandLogo'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { AuthShell } from '@/components/layout/AuthShell'
import { getAuthCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'

export function LoginPage() {
  const navigate = useNavigate()
  const { lang } = usePublicLang()
  const t = getAuthCopy(lang)
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setLoading(true)
    setError('')
    try {
      const { token, user } = await api.login(email, password)
      navigate(completeAuth(token, user))
    } catch (err) {
      setError(err instanceof Error ? err.message : t.loginFailed)
    } finally {
      setLoading(false)
    }
  }

  return (
    <AuthShell>
      <Card className="w-full max-w-md">
        <CardHeader className="items-center text-center">
          <Link to="/" className="mb-2">
            <BrandLogo className="justify-center" imageClassName="size-16" showText={false} />
          </Link>
          <CardTitle>{t.loginTitle}</CardTitle>
          <CardDescription>{t.loginDesc}</CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="space-y-2">
              <Label htmlFor="email">{t.email}</Label>
              <Input id="email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
            </div>
            <div className="space-y-2">
              <Label htmlFor="password">{t.password}</Label>
              <Input id="password" type="password" value={password} onChange={(e) => setPassword(e.target.value)} required />
            </div>
            {error && <p className="text-sm text-red-600">{error}</p>}
            <Button type="submit" className="w-full" disabled={loading}>
              {loading ? t.loginLoading : t.loginSubmit}
            </Button>
            <p className="text-center text-sm">
              {t.noAccount}{' '}
              <Link to="/register" className="text-[var(--color-primary)] hover:underline">
                {t.createAccount}
              </Link>
            </p>
            <p className="text-center text-sm">
              <Link to="/forgot-password" className="text-[var(--color-primary)] hover:underline">
                {t.forgotPassword}
              </Link>
            </p>
            <p className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-center text-xs text-[var(--color-muted-foreground)]">
              <Link to="/privacy-policy" className="hover:underline">
                {t.privacy}
              </Link>
              <Link to="/faq" className="hover:underline">
                {t.faq}
              </Link>
            </p>
          </form>
        </CardContent>
      </Card>
    </AuthShell>
  )
}
