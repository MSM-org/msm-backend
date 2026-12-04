import { documentUrl, writeWithCSRF } from '../../api/client'

export const reportsPath = '/operations/site-reports'
export const declaration = 'I confirm that the information provided in this daily site report is accurate and complete.'
export const statuses = { draft: 'Draft', submitted: 'Submitted', approved: 'Approved' }

export function canReviewReports(role) {
  return ['admin', 'management', 'supervisor'].includes(role)
}

export function canViewReports(role) {
  return role === 'technician' || canReviewReports(role)
}

export function reportTime(value) {
  return value ? new Date(value).toLocaleString() : '—'
}

export function reportProblem(error) {
  if (error.errors) return 'Check the highlighted fields.'
  switch (error.status) {
    case 403: return 'You do not have permission to access this report or perform this action.'
    case 404: return 'This report or file is unavailable.'
    case 409: return 'The report changed. Check its current status.'
    case 413: return 'The file exceeds the upload limit.'
    case 419: return 'Your security token expired. Try again to request a fresh token.'
    default: return 'The report request could not be completed. Please try again.'
  }
}

export function writeReport(path, method, body, signal) {
  return writeWithCSRF(reportsPath + path, method, body, signal, { fieldMessages: true })
}

export async function savedSignaturePng(file, signal) {
  const response = await fetch(documentUrl(file.view_url), { credentials: 'include', cache: 'no-store', signal })
  if (!response.ok) throw Object.assign(new Error('Unable to read the saved signature.'), { status: response.status })
  const blob = await response.blob()
  if (blob.type === 'image/png') return new File([blob], 'signature.png', { type: 'image/png' })
  // Drafts created with the original upload control may contain a JPEG.
  const bitmap = await createImageBitmap(blob)
  const canvas = document.createElement('canvas')
  const scale = Math.min(1, 1280 / Math.max(bitmap.width, bitmap.height))
  canvas.width = Math.max(1, Math.round(bitmap.width * scale))
  canvas.height = Math.max(1, Math.round(bitmap.height * scale))
  canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  bitmap.close()
  const png = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'))
  if (!png || png.size > 5 * 1024 * 1024) throw new Error('Unable to export the saved signature.')
  return new File([png], 'signature.png', { type: 'image/png' })
}

