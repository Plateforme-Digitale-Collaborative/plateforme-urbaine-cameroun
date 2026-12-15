export function getBookingStatusColor(code?: string): string {
  switch (code) {
    case 'ACCEPTEE':
      return 'main-green'
    case 'REFUSEE':
    case 'ANNULEE':
      return 'main-red'
    case 'EN_COURS_DE_TRAITEMENT':
      return 'main-blue'
    default:
      return 'main-yellow'
  }
}
