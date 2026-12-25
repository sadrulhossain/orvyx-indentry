import { useState, type InputHTMLAttributes } from 'react'
import { Icon } from './Icon'

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, 'type' | 'value'> & {
  value: string
  /** What the toggle calls the value: "password" or "PIN". */
  noun?: string
  /** Width of the whole control; the input fills it. */
  wrapperClassName?: string
}

/** A password input with a show/hide button. It hides again once the value is cleared. */
export function PasswordInput({ value, noun = 'password', wrapperClassName = '', className = '', ...props }: Props) {
  const [shown, setShown] = useState(false)
  const [previous, setPrevious] = useState(value)
  if (value !== previous) {
    setPrevious(value)
    if (value === '') setShown(false)
  }
  const label = `${shown ? 'Hide' : 'Show'} ${noun}`

  return (
    <span className={`relative block ${wrapperClassName}`}>
      <input {...props} type={shown ? 'text' : 'password'} value={value} autoCapitalize="none" autoCorrect="off" spellCheck={false} className={`w-full !pr-10 [&::-ms-reveal]:hidden ${className}`} />
      <button type="button" aria-label={label} title={label} onClick={() => setShown(!shown)} className="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-lg text-ink-muted hover:text-primary-700">
        <Icon name={shown ? 'eye-off' : 'eye'} className="size-[18px]" />
      </button>
    </span>
  )
}
