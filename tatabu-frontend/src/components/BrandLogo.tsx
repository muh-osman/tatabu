import { cn } from '@/lib/utils'

type BrandLogoProps = {
  className?: string
  imageClassName?: string
  showText?: boolean
  textClassName?: string
}

export function BrandLogo({
  className,
  imageClassName,
  showText = false,
  textClassName,
}: BrandLogoProps) {
  return (
    <div className={cn('flex items-center gap-3', className)}>
      <img
        src="/logo.png"
        alt="تتبع"
        className={cn('size-10 rounded-xl object-cover', imageClassName)}
      />
      {showText && (
        <div>
          <p className={cn('text-xl font-bold leading-none', textClassName)}>تتبع</p>
        </div>
      )}
    </div>
  )
}
