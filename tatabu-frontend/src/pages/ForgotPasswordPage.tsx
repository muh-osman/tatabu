import { useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '@/lib/api'
import { BrandLogo } from '@/components/BrandLogo'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { AuthShell } from '@/components/layout/AuthShell'
import { getAuthCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'

export function ForgotPasswordPage() {
  const { lang } = usePublicLang()
  const t = getAuthCopy(lang)
  const [email, setEmail] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setLoading(true)
    setError('')
    setMessage('')
    try {
      const response = await api.forgotPassword(email)
      setMessage(response.message)
    } catch (err) {
      setError(err instanceof Error ? err.message : t.sendFailed)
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
          <CardTitle>{t.forgotTitle}</CardTitle>
          <CardDescription>{t.forgotDesc}</CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="space-y-2">
              <Label htmlFor="email">{t.email}</Label>
              <Input
                id="email"
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                required
              />
            </div>
            {message && <p className="text-sm text-green-700">{message}</p>}
            {error && <p className="text-sm text-red-600">{error}</p>}
            <Button type="submit" className="w-full" disabled={loading}>
              {loading ? t.sending : t.sendLink}
            </Button>
            <p className="text-center text-sm">
              <Link to="/login" className="text-[var(--color-primary)] hover:underline">
                {t.backToLogin}
              </Link>
            </p>
          </form>
        </CardContent>
      </Card>
    </AuthShell>
  )
}
