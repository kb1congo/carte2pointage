import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { App } from './App'

describe('App', () => {
  it('affiche la page d’accueil temporaire', () => {
    render(
      <MemoryRouter>
        <App />
      </MemoryRouter>,
    )

    expect(screen.getByRole('heading', { name: 'Carte de Pointage' })).toBeInTheDocument()
    expect(screen.getByText(/socle technique/i)).toBeInTheDocument()
  })
})
