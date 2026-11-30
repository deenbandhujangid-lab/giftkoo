// Removes the previous build's script/style files from Laravel's public folder before a new build.
import fs from 'node:fs'
fs.rmSync('../laravel/public/assets', { recursive: true, force: true })
