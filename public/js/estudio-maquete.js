"use strict";

window.maqueteEstudio = (() => {
    const grade = '<g stroke="#395c97" opacity=".35" fill="none"><path d="M0 38L246 154M0 68L182 154M0 98L119 154M344 38L98 154M344 68L162 154M344 98L225 154"/></g>';
    const cenas = {
        casa: `
            <path d="M53.2 97.5L172.0 145.0L290.8 97.5L290.8 105.5L172.0 153.0L53.2 105.5Z" fill="#25467d"/>
            <path d="M172.0 50.0L290.8 97.5L172.0 145.0L53.2 97.5Z" fill="#6f93d0"/>
            <path d="M150.4 103.3L161.2 107.6L119.8 124.2L109.0 119.8Z" fill="#ccdaf1"/>
            <g transform="translate(175.6 65.8) scale(0.75)">
            <ellipse rx="14" ry="5" fill="#264375" opacity=".7"/>
            <path d="M0 0V-22" stroke="#4b4731" stroke-width="4"/>
            <ellipse cy="-24" rx="12" ry="18" fill="#2f5699"/>
            <ellipse cx="-4" cy="-28" rx="8" ry="13" fill="#6994dc"/>
            </g>
            <path d="M168.4 40.3L238.6 68.4L211.6 52.8L141.4 24.7Z" fill="#1a3769"/>
            <path d="M229.6 99.0L184.6 117.0L184.6 82.0L207.1 51.0L229.6 64.0Z" fill="#cbcfab"/>
            <path d="M123.4 92.5L184.6 117.0L184.6 82.0L123.4 57.5Z" fill="#f7ecd0"/>
            <g>
            <path d="M129.5 85.8L144.2 91.7L144.2 77.0L129.5 71.1Z" fill="#ffc62e"/>
            </g>
            <path d="M167.5 101.0L179.7 105.9L179.7 91.2L167.5 86.3Z" fill="#1a3667"/>
            <path d="M212.5 93.9L201.7 98.2L201.7 82.8L212.5 78.5Z" fill="#1a3667"/>
            <path d="M150.9 103.5L160.7 107.4L160.7 82.2L150.9 78.3Z" fill="#1a3769"/>
            <path d="M114.4 61.9L184.6 90.0L211.6 52.8L141.4 24.7Z" fill="#4a76c0"/>
            <path d="M141.4 24.7L211.6 52.8L184.6 90.0" fill="none" stroke="#0a172c" stroke-width="2.6" stroke-linejoin="round" opacity=".75"/>
            <g transform="translate(87.4 96.8) scale(0.95)">
            <ellipse rx="14" ry="5" fill="#264375" opacity=".7"/>
            <path d="M0 0V-22" stroke="#4b4731" stroke-width="4"/>
            <ellipse cy="-24" rx="12" ry="18" fill="#2f5699"/>
            <ellipse cx="-4" cy="-28" rx="8" ry="13" fill="#6994dc"/>
            </g>
            <g transform="translate(244.0 107.6) scale(0.8)">
            <ellipse rx="14" ry="5" fill="#264375" opacity=".7"/>
            <path d="M0 0V-22" stroke="#4b4731" stroke-width="4"/>
            <ellipse cy="-24" rx="12" ry="18" fill="#2f5699"/>
            <ellipse cx="-4" cy="-28" rx="8" ry="13" fill="#6994dc"/>
            </g>
        `,
        apartamento: `
            <path d="M53.2 97.5L172.0 145.0L290.8 97.5L290.8 105.5L172.0 153.0L53.2 105.5Z" fill="#25467d"/>
            <path d="M172.0 50.0L290.8 97.5L172.0 145.0L53.2 97.5Z" fill="#6f93d0"/>
            <path d="M145.0 98.2L159.4 104.0L114.4 122.0L100.0 116.2Z" fill="#ccdaf1"/>
            <g transform="translate(245.8 98.2) scale(0.8)">
            <ellipse rx="14" ry="5" fill="#264375" opacity=".7"/>
            <path d="M0 0V-22" stroke="#4b4731" stroke-width="4"/>
            <ellipse cy="-24" rx="12" ry="18" fill="#2f5699"/>
            <ellipse cx="-4" cy="-28" rx="8" ry="13" fill="#6994dc"/>
            </g>
            <path d="M217.0 92.5L173.8 109.8L173.8 39.8L217.0 22.5Z" fill="#cbcfab"/>
            <path d="M130.6 92.5L173.8 109.8L173.8 39.8L130.6 22.5Z" fill="#f7ecd0"/>
            <path d="M173.8 5.2L217.0 22.5L173.8 39.8L130.6 22.5Z" fill="#d0ddf3"/>
            <path d="M135.1 85.3L143.2 88.5L143.2 80.5L135.1 77.3Z" fill="#1a3667"/>
            <path d="M212.5 85.3L204.4 88.5L204.4 80.5L212.5 77.3Z" fill="#1a3667"/>
            <path d="M148.6 99.7L156.7 102.9L156.7 87.9L148.6 84.7Z" fill="#1a3769"/>
            <path d="M162.1 96.1L170.2 99.3L170.2 91.3L162.1 88.1Z" fill="#1a3667"/>
            <path d="M185.5 96.1L177.4 99.3L177.4 91.3L185.5 88.1Z" fill="#1a3667"/>
            <path d="M199.0 90.7L190.9 93.9L190.9 85.9L199.0 82.7Z" fill="#1a3667"/>
            <path d="M135.1 73.3L143.2 76.5L143.2 68.5L135.1 65.3Z" fill="#1a3667"/>
            <path d="M212.5 73.3L204.4 76.5L204.4 68.5L212.5 65.3Z" fill="#1a3667"/>
            <path d="M148.6 78.7L156.7 81.9L156.7 73.9L148.6 70.7Z" fill="#1a3667"/>
            <path d="M199.0 78.7L190.9 81.9L190.9 73.9L199.0 70.7Z" fill="#1a3667"/>
            <path d="M162.1 84.1L170.2 87.3L170.2 79.3L162.1 76.1Z" fill="#1a3667"/>
            <path d="M185.5 84.1L177.4 87.3L177.4 79.3L185.5 76.1Z" fill="#1a3667"/>
            <path d="M199.0 78.7L190.9 81.9L190.9 73.9L199.0 70.7Z" fill="#1a3667"/>
            <path d="M135.1 61.3L143.2 64.5L143.2 56.5L135.1 53.3Z" fill="#1a3667"/>
            <path d="M212.5 61.3L204.4 64.5L204.4 56.5L212.5 53.3Z" fill="#1a3667"/>
            <path d="M148.6 66.7L156.7 69.9L156.7 61.9L148.6 58.7Z" fill="#1a3667"/>
            <path d="M199.0 66.7L190.9 69.9L190.9 61.9L199.0 58.7Z" fill="#1a3667"/>
            <path d="M162.1 72.1L170.2 75.3L170.2 67.3L162.1 64.1Z" fill="#1a3667"/>
            <path d="M185.5 72.1L177.4 75.3L177.4 67.3L185.5 64.1Z" fill="#1a3667"/>
            <path d="M199.0 66.7L190.9 69.9L190.9 61.9L199.0 58.7Z" fill="#1a3667"/>
            <path d="M135.1 49.3L143.2 52.5L143.2 44.5L135.1 41.3Z" fill="#1a3667"/>
            <path d="M212.5 49.3L204.4 52.5L204.4 44.5L212.5 41.3Z" fill="#1a3667"/>
            <path d="M148.6 54.7L156.7 57.9L156.7 49.9L148.6 46.7Z" fill="#1a3667"/>
            <path d="M199.0 54.7L190.9 57.9L190.9 49.9L199.0 46.7Z" fill="#1a3667"/>
            <path d="M162.1 60.1L170.2 63.3L170.2 55.3L162.1 52.1Z" fill="#1a3667"/>
            <path d="M185.5 60.1L177.4 63.3L177.4 55.3L185.5 52.1Z" fill="#1a3667"/>
            <path d="M199.0 54.7L190.9 57.9L190.9 49.9L199.0 46.7Z" fill="#1a3667"/>
            <path d="M135.1 37.3L143.2 40.5L143.2 32.5L135.1 29.3Z" fill="#1a3667"/>
            <path d="M212.5 37.3L204.4 40.5L204.4 32.5L212.5 29.3Z" fill="#1a3667"/>
            <path d="M148.6 42.7L156.7 45.9L156.7 37.9L148.6 34.7Z" fill="#1a3667"/>
            <path d="M199.0 42.7L190.9 45.9L190.9 37.9L199.0 34.7Z" fill="#1a3667"/>
            <path d="M162.1 48.1L170.2 51.3L170.2 43.3L162.1 40.1Z" fill="#1a3667"/>
            <path d="M185.5 48.1L177.4 51.3L177.4 43.3L185.5 40.1Z" fill="#1a3667"/>
            <path d="M199.0 42.7L190.9 45.9L190.9 37.9L199.0 34.7Z" fill="#1a3667"/>
            <g>
            <path d="M134.2 50.4L157.6 59.8L157.6 48.8L134.2 39.4Z" fill="#ffc62e"/>
            </g>
            <path d="M145.0 54.7L146.8 55.5L146.8 44.5L145.0 43.7Z" fill="#f7ecd0"/>
            <path d="M191.8 19.6L175.6 26.1L175.6 17.1L191.8 10.6Z" fill="#1a3769"/>
            <path d="M159.4 19.6L175.6 26.1L175.6 17.1L159.4 10.6Z" fill="#4a76c0"/>
            <path d="M175.6 4.1L191.8 10.6L175.6 17.1L159.4 10.6Z" fill="#6f93d0"/>
            <g transform="translate(91.0 98.2) scale(0.95)">
            <ellipse rx="14" ry="5" fill="#264375" opacity=".7"/>
            <path d="M0 0V-22" stroke="#4b4731" stroke-width="4"/>
            <ellipse cy="-24" rx="12" ry="18" fill="#2f5699"/>
            <ellipse cx="-4" cy="-28" rx="8" ry="13" fill="#6994dc"/>
            </g>
        `,
        terreno: `
            <path d="M53.2 97.5L172.0 145.0L290.8 97.5L290.8 105.5L172.0 153.0L53.2 105.5Z" fill="#25467d"/>
            <path d="M172.0 50.0L290.8 97.5L172.0 145.0L53.2 97.5Z" fill="#6f93d0"/>
            <path d="M172.0 61.5L262.0 97.5L172.0 133.5L82.0 97.5Z" fill="#8aa9df"/>
            <path d="M127.0 79.5L217.0 115.5" fill="none" stroke="#6f93d0" stroke-width="2"/>
            <path d="M217.0 79.5L127.0 115.5" fill="none" stroke="#6f93d0" stroke-width="2"/>
            <path d="M172.0 56.5L262.0 92.5" fill="none" stroke="#f7ecd0" stroke-width="2"/>
            <path d="M172.0 51.5L262.0 87.5" fill="none" stroke="#f7ecd0" stroke-width="2"/>
            <path d="M172.0 61.5L172.0 47.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M187.0 67.5L187.0 53.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M202.0 73.5L202.0 59.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M217.0 79.5L217.0 65.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M232.0 85.5L232.0 71.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M247.0 91.5L247.0 77.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M262.0 97.5L262.0 83.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M172.0 56.5L82.0 92.5" fill="none" stroke="#f7ecd0" stroke-width="2"/>
            <path d="M172.0 51.5L82.0 87.5" fill="none" stroke="#f7ecd0" stroke-width="2"/>
            <path d="M172.0 61.5L172.0 47.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M157.0 67.5L157.0 53.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M142.0 73.5L142.0 59.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M127.0 79.5L127.0 65.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M112.0 85.5L112.0 71.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M97.0 91.5L97.0 77.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M82.0 97.5L82.0 83.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <g transform="translate(172.0 97.5) scale(1)">
            <ellipse rx="10" ry="4" fill="#091325" opacity=".35"/>
            <g>
            <path d="M0 0C-5-9-17-19-17-32a17 17 0 1 1 34 0C17-19 5-9 0 0Z" fill="#ffc62e"/>
            <circle cy="-32" r="6.5" fill="#0e1f3b"/>
            </g>
            </g>
            <path d="M262.0 92.5L172.0 128.5" fill="none" stroke="#f7ecd0" stroke-width="2"/>
            <path d="M262.0 87.5L172.0 123.5" fill="none" stroke="#f7ecd0" stroke-width="2"/>
            <path d="M262.0 97.5L262.0 83.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M247.0 103.5L247.0 89.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M232.0 109.5L232.0 95.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M217.0 115.5L217.0 101.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M202.0 121.5L202.0 107.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M187.0 127.5L187.0 113.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M172.0 133.5L172.0 119.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M82.0 92.5L114.4 105.5" fill="none" stroke="#f7ecd0" stroke-width="2"/>
            <path d="M82.0 87.5L114.4 100.5" fill="none" stroke="#f7ecd0" stroke-width="2"/>
            <path d="M82.0 97.5L82.0 83.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M98.2 104.0L98.2 90.0" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M114.4 110.5L114.4 96.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M143.2 117.0L172.0 128.5" fill="none" stroke="#f7ecd0" stroke-width="2"/>
            <path d="M143.2 112.0L172.0 123.5" fill="none" stroke="#f7ecd0" stroke-width="2"/>
            <path d="M143.2 122.0L143.2 108.0" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M157.6 127.8L157.6 113.8" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
            <path d="M172.0 133.5L172.0 119.5" fill="none" stroke="#f7ecd0" stroke-width="3" stroke-linecap="round"/>
        `,
        rural: `
            <path d="M49.6 97.5L172.0 146.5L294.4 97.5L294.4 105.5L172.0 154.5L49.6 105.5Z" fill="#25467d"/>
            <path d="M172.0 48.6L294.4 97.5L172.0 146.5L49.6 97.5Z" fill="#6f93d0"/>
            <path d="M181.0 98.2L185.1 99.9L122.0 125.1L118.0 123.4Z" fill="#446eb5"/>
            <path d="M185.1 99.9L189.1 101.5L126.1 126.7L122.0 125.1Z" fill="#739bde"/>
            <path d="M189.1 101.5L193.2 103.1L130.2 128.3L126.1 126.7Z" fill="#446eb5"/>
            <path d="M193.2 103.1L197.2 104.7L134.2 129.9L130.2 128.3Z" fill="#739bde"/>
            <path d="M197.2 104.7L201.2 106.3L138.2 131.5L134.2 129.9Z" fill="#446eb5"/>
            <path d="M201.2 106.3L205.3 108.0L142.3 133.2L138.2 131.5Z" fill="#739bde"/>
            <path d="M205.3 108.0L209.3 109.6L146.3 134.8L142.3 133.2Z" fill="#446eb5"/>
            <path d="M209.3 109.6L213.4 111.2L150.4 136.4L146.3 134.8Z" fill="#739bde"/>
            <path d="M213.4 111.2L217.4 112.8L154.4 138.0L150.4 136.4Z" fill="#446eb5"/>
            <path d="M217.4 112.8L221.5 114.4L158.5 139.6L154.4 138.0Z" fill="#739bde"/>
            <path d="M221.5 114.4L225.6 116.1L162.6 141.3L158.5 139.6Z" fill="#446eb5"/>
            <path d="M225.6 116.1L229.6 117.7L166.6 142.9L162.6 141.3Z" fill="#739bde"/>
            <path d="M229.6 117.7L233.7 119.3L170.7 144.5L166.6 142.9Z" fill="#446eb5"/>
            <path d="M233.7 119.3L237.7 120.9L174.7 146.1L170.7 144.5Z" fill="#739bde"/>
            <path d="M125.2 67.3L247.6 116.2L240.4 119.1L118.0 70.2Z" fill="#ccdaf1"/>
            <g transform="translate(240.4 93.2)">
            <path d="M-12 0V-44A12 5 0 0 1 12-44V0A12 5 0 0 1-12 0Z" fill="#cbcfab"/>
            <path d="M-12 0V-44A12 5 0 0 1 0-48V5A12 5 0 0 1-12 0Z" fill="#f7ecd0"/>
            <path d="M-13-43C-12-62 12-62 13-43A13 5 0 0 1-13-43Z" fill="#4a76c0"/>
            </g>
            <path d="M188.2 36.8L244.0 59.1L221.5 43.1L165.7 20.8Z" fill="#1a3769"/>
            <path d="M235.0 78.1L199.0 92.5L199.0 68.5L217.0 41.3L235.0 54.1Z" fill="#cbcfab"/>
            <path d="M152.2 73.8L199.0 92.5L199.0 68.5L152.2 49.8Z" fill="#f7ecd0"/>
            <path d="M143.2 54.8L199.0 77.1L221.5 43.1L165.7 20.8Z" fill="#4a76c0"/>
            <path d="M165.7 20.8L221.5 43.1L199.0 77.1" fill="none" stroke="#0a172c" stroke-width="2.6" stroke-linejoin="round" opacity=".75"/>
            <path d="M168.4 80.2L184.6 86.7L184.6 68.7L168.4 62.2Z" fill="#1a3769"/>
            <path d="M168.4 80.2L184.6 68.7" fill="none" stroke="#4a76c0" stroke-width="2"/>
            <path d="M184.6 86.7L168.4 62.2" fill="none" stroke="#4a76c0" stroke-width="2"/>
            <path d="M222.4 73.1L211.6 77.4L211.6 67.4L222.4 63.1Z" fill="#1a3667"/>
            <g transform="translate(112.6 83.8) scale(0.95)">
            <ellipse rx="14" ry="5" fill="#264375" opacity=".7"/>
            <path d="M0 0V-22" stroke="#4b4731" stroke-width="4"/>
            <ellipse cy="-24" rx="12" ry="18" fill="#2f5699"/>
            <ellipse cx="-4" cy="-28" rx="8" ry="13" fill="#6994dc"/>
            </g>
            <g transform="translate(145.0 101.1) scale(0.75)">
            <ellipse rx="14" ry="5" fill="#264375" opacity=".7"/>
            <path d="M0 0V-22" stroke="#4b4731" stroke-width="4"/>
            <ellipse cy="-24" rx="12" ry="18" fill="#2f5699"/>
            <ellipse cx="-4" cy="-28" rx="8" ry="13" fill="#6994dc"/>
            </g>
            <g transform="translate(80.2 98.2) scale(0.8)">
            <ellipse rx="14" ry="5" fill="#264375" opacity=".7"/>
            <path d="M0 0V-22" stroke="#4b4731" stroke-width="4"/>
            <ellipse cy="-24" rx="12" ry="18" fill="#2f5699"/>
            <ellipse cx="-4" cy="-28" rx="8" ry="13" fill="#6994dc"/>
            </g>
        `,
        pista: `
            <path d="M172.0 50.0L290.8 97.5L172.0 145.0L53.2 97.5Z" fill="#142c55"/>
            <path d="M172.0 50.0L290.8 97.5L172.0 145.0L53.2 97.5L172.0 50.0" fill="none" stroke="#456aa9" stroke-width="2" stroke-dasharray="5 4" stroke-linejoin="round" stroke-linecap="round"/>
            <path d="M229.6 99.0L184.6 117.0L184.6 82.0L207.1 51.0L229.6 64.0Z" fill="#f3d489" fill-opacity=".1"/>
            <path d="M123.4 92.5L184.6 117.0L184.6 82.0L123.4 57.5Z" fill="#f3d489" fill-opacity=".16"/>
            <path d="M123.4 57.5L184.6 82.0L207.1 51.0L145.9 26.5Z" fill="#f3d489" fill-opacity=".24"/>
            <path d="M123.4 92.5L184.6 117.0L229.6 99.0L229.6 64.0L207.1 51.0L145.9 26.5L123.4 57.5L123.4 92.5" fill="none" stroke="#f3d489" stroke-width="2.4" stroke-dasharray="5 4" stroke-linejoin="round" stroke-linecap="round"/>
            <path d="M123.4 57.5L184.6 82.0L207.1 51.0" fill="none" stroke="#f3d489" stroke-width="2.4" stroke-dasharray="5 4" stroke-linejoin="round" stroke-linecap="round"/>
            <path d="M184.6 82.0L184.6 117.0" fill="none" stroke="#f3d489" stroke-width="2.4" stroke-dasharray="5 4" stroke-linejoin="round" stroke-linecap="round"/>
            <g transform="translate(152.2 99.4) scale(0.95)">
            <ellipse rx="10" ry="4" fill="#091325" opacity=".35"/>
            <g>
            <path d="M0 0C-5-9-17-19-17-32a17 17 0 1 1 34 0C17-19 5-9 0 0Z" fill="#ffc62e"/>
            <text y="-25" text-anchor="middle" fill="#0e1f3b" style="font: 800 19px Archivo, system-ui, sans-serif">?</text>
            </g>
            </g>
        `,
        vendida: `
            <path d="M53.2 97.5L172.0 145.0L290.8 97.5L290.8 105.5L172.0 153.0L53.2 105.5Z" fill="#273f69"/>
            <path d="M172.0 50.0L290.8 97.5L172.0 145.0L53.2 97.5Z" fill="#5376b0"/>
            <path d="M166.6 102.6L177.4 106.9L127.0 127.0L116.2 122.7Z" fill="#a6b7d5"/>
            <path d="M184.6 39.6L254.8 67.6L227.8 52.0L157.6 24.0Z" fill="#344b72"/>
            <path d="M245.8 98.2L200.8 116.2L200.8 81.2L223.3 50.2L245.8 63.2Z" fill="#7d94bc"/>
            <path d="M139.6 91.8L200.8 116.2L200.8 81.2L139.6 56.8Z" fill="#abbbd5"/>
            <g>
            <path d="M145.7 85.1L160.4 91.0L160.4 76.3L145.7 70.4Z" fill="#39517b"/>
            </g>
            <path d="M183.7 100.3L195.9 105.2L195.9 90.5L183.7 85.6Z" fill="#39517b"/>
            <path d="M228.7 93.2L217.9 97.5L217.9 82.1L228.7 77.8Z" fill="#39517b"/>
            <path d="M167.1 102.8L176.9 106.7L176.9 81.5L167.1 77.6Z" fill="#344b72"/>
            <path d="M130.6 61.2L200.8 89.2L227.8 52.0L157.6 24.0Z" fill="#5472a5"/>
            <path d="M157.6 24.0L227.8 52.0L200.8 89.2" fill="none" stroke="#0a172c" stroke-width="2.6" stroke-linejoin="round" opacity=".75"/>
            <g transform="translate(92.8 100.4)">
            <ellipse rx="9" ry="3" fill="#091325" opacity=".35"/>
            <path d="M0 0V-44" stroke="#ccdaf1" stroke-width="4" stroke-linecap="round"/>
            <g>
            <rect x="-40.0" y="-52" width="80" height="27" rx="4" fill="#d9e0ed"/>
            <text y="-33.5" text-anchor="middle" fill="#172e56" style="font: 800 14px Archivo, system-ui, sans-serif">VENDIDO</text>
            </g>
            </g>
        `,
    };
    return tipo => `<svg viewBox="0 0 344 154" aria-hidden="true">${grade}${Object.hasOwn(cenas, tipo) ? cenas[tipo] : cenas.casa}</svg>`;
})();
