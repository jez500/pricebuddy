import { defineClientConfig } from 'vuepress/client'

// The default theme no longer loads .vuepress/styles by itself, so import the site styles here.
import './styles/index.scss'

export default defineClientConfig({})
