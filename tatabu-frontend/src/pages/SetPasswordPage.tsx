import { useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { api, completeAuth } from '@/lib/api'
import { BrandLogo } from '@/components/BrandLogo'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { AuthShell } from '@/components/layout/AuthShell'
import { getAuthCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'

export function SetPasswordPage() {
  const navigate = useNavigate()
  const { lang } = usePublicLang()
  const t = getAuthCopy(lang)
  const [searchParams] = useSearchParams()
  const email = searchParams.get('email') ?? ''
  const token = searchParams.get('token') ?? ''

  const [password, setPassword] = useState('')
  const [passwordConfirmation, setPasswordConfirmation] = useState('')
  const [validating, setValidating] = useState(true)
  const [tokenValid, setTokenValid] = useState(false)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)

  useEffect(() => {
    if (!email || !token) {
      setValidating(false)
      setTokenValid(false)
      setError(t.incompleteLink)
      return
    }

    api
      .validatePasswordReset(email, token)
      .then(() => {
        setTokenValid(true)
      })
      .catch((err) => {
        setTokenValid(false)
        setError(err instanceof Error ? err.message : t.invalidLink)
      })
      .finally(() => setValidating(false))
  }, [email, token, t.incompleteLink, t.invalidLink])

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setLoading(true)
    setError('')
    try {
      const { token: authToken, user } = await api.resetPassword({
        email,
        token,
        password,
        password_confirmation: passwordConfirmation,
      })
      navigate(completeAuth(authToken, user))
    } catch (err) {
      setError(err instanceof Error ? err.message : t.setPasswordFailed)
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
          <CardTitle>{t.setPasswordTitle}</CardTitle>
          <CardDescription>{t.setPasswordDesc}</CardDescription>
        </CardHeader>
        <CardContent>
          {validating ? (
            <p className="text-sm text-[var(--color-muted-foreground)]">{t.validatingLink}</p>
          ) : !tokenValid ? (
            <div className="space-y-4">
              <p className="text-sm text-red-600">{error || t.invalidLink}</p>
              <Button variant="outline" className="w-full" asChild>
                <Link to="/forgot-password">{t.requestNewLink}</Link>
              </Button>
            </div>
          ) : (
            <form onSubmit={handleSubmit} className="space-y-4">
              <div className="space-y-2">
                <Label htmlFor="email">{t.email}</Label>
                <Input id="email" type="email" value={email} readOnly dir="ltr" />
              </div>
              <div className="space-y-2">
                <Label htmlFor="password">{t.newPassword}</Label>
                <Input
                  id="password"
                  type="password"
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  minLength={8}
                  required
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="password_confirmation">{t.confirmPassword}</Label>
                <Input
                  id="password_confirmation"
                  type="password"
                  value={passwordConfirmation}
                  onChange={(e) => setPasswordConfirmation(e.target.value)}
                  minLength={8}
                  required
                />
              </div>
              {error && <p className="text-sm text-red-600">{error}</p>}
              <Button type="submit" className="w-full" disabled={loading}>
                {loading ? t.saving : t.saveAndLogin}
              </Button>
            </form>
          )}
        </CardContent>
      </Card>
    </AuthShell>
  )
}
