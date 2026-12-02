import {
  Chart,
  CategoryScale,
  LinearScale,
  BarElement,
  LineElement,
  PointElement,
  BarController,
  LineController,
  Filler,
  Tooltip,
  Legend,
} from 'chart.js'

Chart.register(
  CategoryScale,
  LinearScale,
  BarElement,
  LineElement,
  PointElement,
  BarController,
  LineController,
  Filler,
  Tooltip,
  Legend,
)

export const numberFormats = {
  baht: new Intl.NumberFormat('th-TH', { style: 'currency', currency: 'THB' }),
  bahtPlain: new Intl.NumberFormat('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
  count: new Intl.NumberFormat('th-TH'),
  compact: new Intl.NumberFormat('th-TH', { notation: 'compact', maximumFractionDigits: 1 }),
}

export const { baht, bahtPlain, compact } = numberFormats
